<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChatSendRequest;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class ChatController extends Controller
{
    public function adminIndex(): Response
    {
        return Inertia::render('Admin/Chats', [
            'conversations' => ChatService::conversations($this->pdo()),
        ]);
    }

    public function conversations(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ChatService::conversations($this->pdo()),
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = (string) $user->role;
        $targetUserId = $this->resolveAdminTargetUserId($role, $request->query('user_id'));

        if ($targetUserId === false) {
            return $this->jsonError('Pengguna tidak valid.', 422);
        }

        return $this->runChatJson(function () use ($user, $role, $targetUserId) {
            $rows = ChatService::history($this->pdo(), (int) $user->id, $role, $targetUserId);
            return response()->json(['status' => 'success', 'data' => $rows]);
        });
    }

    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'user') {
            return $this->jsonError('Akses khusus pengguna.', 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'unread_count' => ChatService::unreadForUser($this->pdo(), (int) $user->id),
            ],
        ]);
    }

    public function send(ChatSendRequest $request): JsonResponse
    {
        $user = $request->user();
        $role = (string) $user->role;
        $targetUserId = $this->resolveAdminTargetUserId($role, $request->input('user_id'));

        if ($targetUserId === false) {
            return $this->jsonError('Pengguna tujuan tidak valid.', 422);
        }

        return $this->runChatJson(function () use ($user, $role, $targetUserId, $request) {
            $saved = ChatService::send(
                $this->pdo(),
                (int) $user->id,
                $role,
                $targetUserId,
                (string) $request->validated('message')
            );

            return response()->json([
                'status' => 'success',
                'data' => $saved,
            ], 201);
        });
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = (string) $user->role;
        $targetUserId = $this->resolveAdminTargetUserId($role, $request->input('user_id'));

        if ($targetUserId === false) {
            return $this->jsonError('Pengguna tidak valid.', 422);
        }

        return $this->runChatJson(function () use ($user, $role, $targetUserId) {
            $updated = ChatService::markRead($this->pdo(), (int) $user->id, $role, $targetUserId);
            return response()->json([
                'status' => 'success',
                'data' => ['updated' => $updated],
            ]);
        });
    }

    /**
     * Untuk admin, kembalikan int target user_id yang valid atau false jika tidak valid.
     * Untuk user biasa, selalu kembalikan null agar tidak bisa memalsukan target user.
     *
     * @param mixed $rawUserId
     * @return int|null|false
     */
    private function resolveAdminTargetUserId(string $role, $rawUserId)
    {
        if ($role !== 'admin') {
            return null;
        }

        $parsed = filter_var($rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $parsed === false ? false : (int) $parsed;
    }

    /**
     * @param callable(): JsonResponse $fn
     */
    private function runChatJson(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), 422);
        } catch (RuntimeException $e) {
            return $this->jsonError($e->getMessage(), 404);
        }
    }

    private function jsonError(string $message, int $status): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
        ], $status);
    }
}
