<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Services\AuthService;
use App\Services\ChatService;


final class ChatServiceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = test_pdo();
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function createAdmin(string $email = 'chatadmin@example.com', string $name = 'Chat Admin'): int
    {
        $hash = password_hash('Passw0rd!', PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("INSERT INTO tb_user (name, email, password, role) VALUES (?, ?, ?, 'admin')");
        $stmt->execute([$name, $email, $hash]);
        return (int) $this->pdo->lastInsertId();
    }

    public function testUserAndAdminTwoWayChatUnreadCountsAndMarkRead(): void
    {
        $userA = AuthService::register($this->pdo, [
            'name'     => 'User Chat A',
            'email'    => 'chata@example.com',
            'password' => 'Passw0rd!',
        ]);
        $userB = AuthService::register($this->pdo, [
            'name'     => 'User Chat B',
            'email'    => 'chatb@example.com',
            'password' => 'Passw0rd!',
        ]);
        $adminId = $this->createAdmin();

        $msg1 = ChatService::send($this->pdo, $userA, 'user', null, '  Halo admin, butuh bantuan.  ');
        $this->assertSame($userA, (int) $msg1['user_id']);
        $this->assertSame('user', $msg1['sender_role']);
        $this->assertSame('Halo admin, butuh bantuan.', $msg1['message']);
        $this->assertSame(0, (int) $msg1['is_read']);

        $this->assertSame(0, ChatService::unreadForUser($this->pdo, $userA));

        $convs = ChatService::conversations($this->pdo);
        $convA = null;
        foreach ($convs as $c) {
            if ((int) $c['user_id'] === $userA) {
                $convA = $c;
                break;
            }
        }
        $this->assertNotNull($convA);
        $this->assertSame(1, (int) $convA['unread_count']);
        $this->assertSame('Halo admin, butuh bantuan.', $convA['last_message']);

        // Admin marks user A messages as read, then replies
        $markedByAdmin = ChatService::markRead($this->pdo, $adminId, 'admin', $userA);
        $this->assertSame(1, $markedByAdmin);

        $reply = ChatService::send($this->pdo, $adminId, 'admin', $userA, 'Siap, ada yang bisa dibantu?');
        $this->assertSame('admin', $reply['sender_role']);
        $this->assertSame(1, ChatService::unreadForUser($this->pdo, $userA));
        $this->assertSame(0, ChatService::unreadForUser($this->pdo, $userB));

        // User B history must remain isolated and empty
        $historyB = ChatService::history($this->pdo, $userB, 'user');
        $this->assertCount(0, $historyB);

        // User A reads admin reply
        $markedByUser = ChatService::markRead($this->pdo, $userA, 'user');
        $this->assertSame(1, $markedByUser);
        $this->assertSame(0, ChatService::unreadForUser($this->pdo, $userA));

        $historyA = ChatService::history($this->pdo, $userA, 'user');
        $this->assertCount(2, $historyA);
        $this->assertSame('Halo admin, butuh bantuan.', $historyA[0]['message']);
        $this->assertSame('Siap, ada yang bisa dibantu?', $historyA[1]['message']);
    }

    public function testValidationAndRoleGuards(): void
    {
        $userId = AuthService::register($this->pdo, [
            'name'     => 'Valid Chat',
            'email'    => 'chatvalid@example.com',
            'password' => 'Passw0rd!',
        ]);
        $adminId = $this->createAdmin('chatadmin2@example.com');

        // Empty message rejected
        try {
            ChatService::send($this->pdo, $userId, 'user', null, "   \n\t  ");
            $this->fail('Pesan kosong seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('wajib diisi', $e->getMessage());
        }

        // > 2000 UTF-8 characters rejected
        $tooLong = str_repeat('a', 2001);
        try {
            ChatService::send($this->pdo, $userId, 'user', null, $tooLong);
            $this->fail('Pesan lebih dari 2000 karakter seharusnya ditolak.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('2.000', $e->getMessage());
        }

        // Exactly 2000 characters succeeds
        $exact = str_repeat('x', 2000);
        $saved = ChatService::send($this->pdo, $userId, 'user', null, $exact);
        $this->assertSame(2000, mb_strlen((string) $saved['message'], 'UTF-8'));

        // Admin cannot message another admin account as conversation target
        $this->expectException(RuntimeException::class);
        ChatService::send($this->pdo, $adminId, 'admin', $adminId, 'Tes ke admin');
    }

    public function testHistoryLimitChronologicalAndDeleteAccountCleanup(): void
    {
        $userId = AuthService::register($this->pdo, [
            'name'     => 'Bulk Chat User',
            'email'    => 'chatbulk@example.com',
            'password' => 'Passw0rd!',
        ]);
        $otherId = AuthService::register($this->pdo, [
            'name'     => 'Other Chat User',
            'email'    => 'chatother@example.com',
            'password' => 'Passw0rd!',
        ]);

        for ($i = 1; $i <= 205; $i++) {
            ChatService::send($this->pdo, $userId, 'user', null, "Pesan #{$i}");
        }
        ChatService::send($this->pdo, $otherId, 'user', null, 'Pesan user lain');

        $history = ChatService::history($this->pdo, $userId, 'user', null, 200);
        $this->assertCount(200, $history);
        $this->assertSame('Pesan #6', $history[0]['message']);
        $this->assertSame('Pesan #205', $history[199]['message']);

        AuthService::deleteAccount($this->pdo, $userId, 'chatbulk@example.com');

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM tb_chat_messages WHERE user_id = ?');
        $stmt->execute([$userId]);
        $this->assertSame(0, (int) $stmt->fetchColumn());

        $stmt->execute([$otherId]);
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }
}
