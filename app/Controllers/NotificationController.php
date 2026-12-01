<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\NotificationService;

final class NotificationController extends Controller
{
    public function __construct(
        Request $request,
        private readonly NotificationService $notifications
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $page = max(1, $this->request->int('page', 1));
        $perPage = 20;
        $total = (int) Database::scalar('SELECT COUNT(*) FROM notifications WHERE user_id = :id', ['id' => $userId]);

        return $this->view('dashboard/notifications', [
            'pageTitle' => 'Notifications',
            'user' => $user,
            'notifications' => Database::all(
                'SELECT * FROM notifications WHERE user_id = :id ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
                ['id' => $userId]
            ),
            'preferences' => $this->notifications->preferences($userId),
            'unread' => $this->notifications->unreadCount($userId),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
        ], 'dashboard');
    }

    public function read(string $id): Response
    {
        $user = $this->requireUser();
        Database::execute(
            'UPDATE notifications SET read_at = :now WHERE id = :id AND user_id = :uid AND read_at IS NULL',
            ['now' => now(), 'id' => (int) $id, 'uid' => $user['id']]
        );
        return $this->json(['ok' => true]);
    }

    public function readAll(): Response
    {
        $user = $this->requireUser();
        Database::execute(
            'UPDATE notifications SET read_at = :now WHERE user_id = :uid AND read_at IS NULL',
            ['now' => now(), 'uid' => $user['id']]
        );
        Session::flash('success', 'All notifications marked as read.');
        return $this->back('/notifications');
    }

    public function preferences(): Response
    {
        $user = $this->requireUser();
        $this->notifications->updatePreferences((int) $user['id'], $this->request->all());
        Session::flash('success', 'Notification preferences saved.');
        return $this->back('/notifications');
    }
}
