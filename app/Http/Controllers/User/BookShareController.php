<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreBookShareInviteRequest;
use App\Mail\BookShareInvitationMail;
use App\Models\BukuTabungan;
use App\Services\BookAccessService;
use App\Services\SystemLogger;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use PDO;
use Throwable;

class BookShareController extends Controller
{
    /**
     * Mengirim undangan kolaborasi buku tabungan melalui email (hanya oleh pemilik buku).
     */
    public function invite(StoreBookShareInviteRequest $request, BukuTabungan $buku): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        abort_if(!BookAccessService::isOwner($pdo, (int) $buku->id, $uid), 403, 'Hanya pemilik buku tabungan yang dapat mengundang anggota.');

        $email = strtolower(trim((string) $request->validated('email')));
        $role = (string) $request->validated('role');

        if (strcasecmp($email, (string) $request->user()->email) === 0) {
            return back()
                ->withErrors(['email' => 'Anda tidak dapat mengundang email Anda sendiri.'])
                ->with('error', 'Anda tidak dapat mengundang email Anda sendiri.');
        }

        $stmtExistingMember = $pdo->prepare("
            SELECT 1
            FROM tb_buku_tabungan_members m
            JOIN tb_user u ON m.user_id = u.id
            WHERE m.buku_tabungan_id = ? AND LOWER(u.email) = LOWER(?)
            LIMIT 1
        ");
        $stmtExistingMember->execute([(int) $buku->id, $email]);
        if ($stmtExistingMember->fetchColumn() !== false) {
            return back()
                ->withErrors(['email' => 'Pengguna dengan email tersebut sudah menjadi anggota buku tabungan ini.'])
                ->with('error', 'Pengguna dengan email tersebut sudah menjadi anggota buku tabungan ini.');
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        $expiresAt = (new DateTimeImmutable('+7 days', $tz))->format('Y-m-d H:i:s');
        $token = bin2hex(random_bytes(32));

        // Cabut undangan pending sebelumnya untuk email yang sama pada buku yang sama
        $stmtRevokeOld = $pdo->prepare("
            UPDATE tb_buku_tabungan_invitations
            SET status = 'revoked'
            WHERE buku_tabungan_id = ? AND LOWER(invitee_email) = LOWER(?) AND status = 'pending'
        ");
        $stmtRevokeOld->execute([(int) $buku->id, $email]);

        $stmtIns = $pdo->prepare("
            INSERT INTO tb_buku_tabungan_invitations
            (buku_tabungan_id, inviter_id, invitee_email, role, token, status, expires_at)
            VALUES (?, ?, ?, ?, ?, 'pending', ?)
        ");
        $stmtIns->execute([(int) $buku->id, $uid, $email, $role, $token, $expiresAt]);

        $acceptUrl = route('invitations.show', ['token' => $token]);
        $mailPayload = [
            'token' => $token,
            'nama_buku' => (string) $buku->nama_buku,
            'inviter_name' => (string) $request->user()->name,
            'inviter_email' => (string) $request->user()->email,
            'invitee_email' => $email,
            'role' => $role,
            'expires_at' => $expiresAt,
            'accept_url' => $acceptUrl,
        ];

        $mailSent = true;
        try {
            Mail::to($email)->send(new BookShareInvitationMail($mailPayload));
        } catch (Throwable $e) {
            $mailSent = false;
            Log::warning('Pengiriman email undangan kolaborasi gagal lewat SMTP, tautan undangan tetap aktif.', [
                'email' => $email,
                'book_id' => (int) $buku->id,
                'error' => $e->getMessage(),
            ]);
        }

        SystemLogger::write(
            $pdo,
            $this->actor($request),
            "Mengundang {$email} sebagai {$role} ke buku \"{$buku->nama_buku}\""
        );

        $redirect = back()->with('success', "Undangan kolaborasi untuk {$email} ({$role}) berhasil dibuat.");
        if (!$mailSent) {
            $redirect->with('warning', "Server email SMTP sedang tidak aktif; bagikan tautan ini langsung: {$acceptUrl}");
        }
        return $redirect;
    }

    /**
     * Menampilkan halaman persetujuan/penolakan undangan kolaborasi berdasarkan token.
     */
    public function showInvitation(Request $request, string $token): Response
    {
        $pdo = $this->pdo();
        $inv = $this->findInvitationByToken($pdo, $token);
        $userEmail = strtolower(trim((string) $request->user()->email));

        if (!$inv) {
            return Inertia::render('User/InvitationAccept', [
                'invitation' => null,
                'state' => 'invalid',
                'email_mismatch' => false,
            ]);
        }

        $isExpired = strtotime((string) $inv['expires_at']) <= time();
        $state = (string) $inv['status'];
        if ($state === 'pending' && $isExpired) {
            $state = 'expired';
        }

        $emailMismatch = strcasecmp((string) $inv['invitee_email'], $userEmail) !== 0;

        return Inertia::render('User/InvitationAccept', [
            'invitation' => [
                'id' => (int) $inv['id'],
                'token' => (string) $inv['token'],
                'buku_tabungan_id' => (int) $inv['buku_tabungan_id'],
                'nama_buku' => (string) $inv['nama_buku'],
                'inviter_name' => (string) $inv['inviter_name'],
                'inviter_email' => (string) $inv['inviter_email'],
                'invitee_email' => (string) $inv['invitee_email'],
                'role' => (string) $inv['role'],
                'status' => (string) $inv['status'],
                'expires_at' => (string) $inv['expires_at'],
            ],
            'state' => $state,
            'email_mismatch' => $emailMismatch,
        ]);
    }

    /**
     * Menerima undangan kolaborasi dan menambahkan user ke tb_buku_tabungan_members.
     */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();
        $uid = (int) $user->id;
        $userEmail = strtolower(trim((string) $user->email));
        $pdo = $this->pdo();

        $useNested = $pdo->inTransaction();
        $spActive = false;
        if ($useNested) {
            $pdo->exec('SAVEPOINT sp_invite_accept');
            $spActive = true;
        } else {
            $pdo->beginTransaction();
        }

        $cleanupTx = static function () use ($pdo, $useNested, &$spActive): void {
            if ($useNested) {
                if ($spActive) {
                    $pdo->exec('ROLLBACK TO SAVEPOINT sp_invite_accept');
                    $spActive = false;
                }
            } elseif ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        };

        try {
            $stmt = $pdo->prepare("
                SELECT i.*, b.nama_buku
                FROM tb_buku_tabungan_invitations i
                JOIN tb_buku_tabungan b ON i.buku_tabungan_id = b.id
                WHERE i.token = ?
                FOR UPDATE
            ");
            $stmt->execute([$token]);
            $inv = $stmt->fetch();

            if (!$inv) {
                $cleanupTx();
                return redirect()->route('accounts.index')->with('error', 'Undangan kolaborasi tidak ditemukan.');
            }

            if (strcasecmp((string) $inv['invitee_email'], $userEmail) !== 0) {
                $cleanupTx();
                abort(403, 'Undangan ini ditujukan untuk email akun yang berbeda.');
            }

            if ((string) $inv['status'] !== 'pending') {
                $cleanupTx();
                return redirect()->route('accounts.index')->with('info', 'Undangan ini sudah tidak berstatus menunggu.');
            }

            if (strtotime((string) $inv['expires_at']) <= time()) {
                $cleanupTx();
                return redirect()->route('accounts.index')->with('error', 'Undangan kolaborasi sudah kedaluwarsa.');
            }

            $stmtMember = $pdo->prepare("
                INSERT INTO tb_buku_tabungan_members (buku_tabungan_id, user_id, role)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE role = VALUES(role)
            ");
            $stmtMember->execute([(int) $inv['buku_tabungan_id'], $uid, (string) $inv['role']]);

            $stmtUpd = $pdo->prepare("
                UPDATE tb_buku_tabungan_invitations
                SET status = 'accepted'
                WHERE id = ?
            ");
            $stmtUpd->execute([(int) $inv['id']]);

            SystemLogger::write(
                $pdo,
                $this->actor($request),
                "Menerima undangan buku bersama \"{$inv['nama_buku']}\" sebagai {$inv['role']}"
            );

            if ($useNested) {
                if ($spActive) {
                    $pdo->exec('RELEASE SAVEPOINT sp_invite_accept');
                    $spActive = false;
                }
            } else {
                $pdo->commit();
            }

            return redirect()->route('accounts.index')
                ->with('success', "Berhasil bergabung ke buku tabungan \"{$inv['nama_buku']}\".");
        } catch (Throwable $e) {
            $cleanupTx();
            throw $e;
        }
    }

    /**
     * Menolak undangan kolaborasi.
     */
    public function decline(Request $request, string $token): RedirectResponse
    {
        $pdo = $this->pdo();
        $inv = $this->findInvitationByToken($pdo, $token);
        if (!$inv) {
            return redirect()->route('accounts.index')->with('error', 'Undangan tidak ditemukan.');
        }

        abort_if(
            strcasecmp((string) $inv['invitee_email'], (string) $request->user()->email) !== 0,
            403,
            'Undangan ini ditujukan untuk email akun yang berbeda.'
        );

        if ((string) $inv['status'] === 'pending') {
            $stmt = $pdo->prepare("UPDATE tb_buku_tabungan_invitations SET status = 'declined' WHERE id = ?");
            $stmt->execute([(int) $inv['id']]);
            SystemLogger::write($pdo, $this->actor($request), "Menolak undangan buku bersama \"{$inv['nama_buku']}\"");
        }

        return redirect()->route('accounts.index')->with('info', 'Undangan kolaborasi telah ditolak.');
    }

    /**
     * Menghapus anggota dari buku tabungan (pemilik menghapus anggota, atau anggota keluar sendiri).
     */
    public function removeMember(Request $request, BukuTabungan $buku, int $memberUserId): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        $isOwner = BookAccessService::isOwner($pdo, (int) $buku->id, $uid);
        abort_if(!$isOwner && $uid !== $memberUserId, 403, 'Anda tidak memiliki hak menghapus anggota ini.');

        if ((int) $buku->user_id === $memberUserId) {
            return back()->with('error', 'Pemilik utama buku tabungan tidak dapat dihapus.');
        }

        $stmt = $pdo->prepare('DELETE FROM tb_buku_tabungan_members WHERE buku_tabungan_id = ? AND user_id = ?');
        $stmt->execute([(int) $buku->id, $memberUserId]);

        SystemLogger::write($pdo, $this->actor($request), "Menghapus akses user #{$memberUserId} dari buku \"{$buku->nama_buku}\"");

        return back()->with('info', $uid === $memberUserId ? 'Anda telah keluar dari buku tabungan bersama.' : 'Akses kolaborator berhasil dicabut.');
    }

    /**
     * Membatalkan undangan tertunda (hanya oleh pemilik buku tabungan).
     */
    public function revokeInvitation(Request $request, BukuTabungan $buku, int $invitationId): RedirectResponse
    {
        $uid = (int) $request->user()->id;
        $pdo = $this->pdo();

        abort_if(!BookAccessService::isOwner($pdo, (int) $buku->id, $uid), 403, 'Hanya pemilik buku yang dapat membatalkan undangan.');

        $stmt = $pdo->prepare("
            UPDATE tb_buku_tabungan_invitations
            SET status = 'revoked'
            WHERE id = ? AND buku_tabungan_id = ? AND status = 'pending'
        ");
        $stmt->execute([$invitationId, (int) $buku->id]);

        SystemLogger::write($pdo, $this->actor($request), "Membatalkan undangan #{$invitationId} untuk buku \"{$buku->nama_buku}\"");

        return back()->with('info', 'Undangan kolaborasi berhasil dibatalkan.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findInvitationByToken(PDO $pdo, string $token): ?array
    {
        $stmt = $pdo->prepare("
            SELECT i.*, b.nama_buku, u.name AS inviter_name, u.email AS inviter_email
            FROM tb_buku_tabungan_invitations i
            JOIN tb_buku_tabungan b ON i.buku_tabungan_id = b.id
            JOIN tb_user u ON i.inviter_id = u.id
            WHERE i.token = ?
            LIMIT 1
        ");
        $stmt->execute([trim($token)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
