<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookShareInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<string, mixed> $invitation
     */
    public function __construct(public array $invitation)
    {
    }

    public function envelope(): Envelope
    {
        $bookName = (string) ($this->invitation['nama_buku'] ?? 'Buku Tabungan');
        return new Envelope(
            subject: "Undangan Kolaborasi Buku Tabungan \"{$bookName}\" - SisaJejakUang",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.book-share-invitation',
            with: [
                'inviterName' => (string) ($this->invitation['inviter_name'] ?? 'Pengguna'),
                'inviterEmail' => (string) ($this->invitation['inviter_email'] ?? ''),
                'bookName' => (string) ($this->invitation['nama_buku'] ?? 'Buku Tabungan'),
                'roleLabel' => ($this->invitation['role'] ?? 'editor') === 'viewer' ? 'Viewer (Lihat Saja)' : 'Editor (Catat & Ubah)',
                'acceptUrl' => (string) ($this->invitation['accept_url'] ?? url('/invitations/' . ($this->invitation['token'] ?? ''))),
                'expiresAt' => (string) ($this->invitation['expires_at'] ?? ''),
            ],
        );
    }
}
