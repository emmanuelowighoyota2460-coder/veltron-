<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\NotificationService;

final class SupportController extends Controller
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
        $tickets = Database::all(
            'SELECT * FROM support_tickets WHERE user_id = :id ORDER BY id DESC LIMIT 30',
            ['id' => $user['id']]
        );

        return $this->view('dashboard/support', [
            'pageTitle' => 'Support',
            'user' => $user,
            'tickets' => $tickets,
            'openCount' => count(array_filter($tickets, static fn (array $t): bool => in_array($t['status'], ['open', 'pending'], true))),
        ], 'dashboard');
    }

    public function create(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'subject' => 'required|min:3|max:190',
                'category' => 'required|in:general,orders,wallet,technical,security',
                'message' => 'required|min:10|max:5000',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $ticketId = Database::transaction(function () use ($user, $data): int {
            $id = Database::insert('support_tickets', [
                'uuid' => uuid(),
                'user_id' => (int) $user['id'],
                'subject' => (string) $data['subject'],
                'category' => (string) $data['category'],
                'priority' => 'normal',
                'status' => 'open',
                'last_reply_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Database::insert('support_messages', [
                'ticket_id' => $id,
                'user_id' => (int) $user['id'],
                'is_staff' => 0,
                'body' => (string) $data['message'],
                'created_at' => now(),
            ]);
            return $id;
        });

        $this->notifications->notify(
            (int) $user['id'],
            'support.created',
            'Support ticket received',
            'We received your ticket "' . $data['subject'] . '". Our team will reply as soon as possible.',
            ['ticket' => $ticketId],
            true
        );

        Session::flash('success', 'Your ticket has been created.');
        return $this->redirect('/support/' . $ticketId);
    }

    public function show(string $id): Response
    {
        $user = $this->requireUser();
        $ticket = Database::first('SELECT * FROM support_tickets WHERE id = :id AND user_id = :uid', [
            'id' => (int) $id,
            'uid' => $user['id'],
        ]);
        if ($ticket === null) {
            $this->abort(404, 'Ticket not found.');
        }
        $messages = Database::all(
            'SELECT m.*, u.name AS author_name FROM support_messages m
             LEFT JOIN users u ON u.id = m.user_id
             WHERE m.ticket_id = :id ORDER BY m.id ASC',
            ['id' => $ticket['id']]
        );

        return $this->view('dashboard/ticket', [
            'pageTitle' => $ticket['subject'],
            'user' => $user,
            'ticket' => $ticket,
            'messages' => $messages,
        ], 'dashboard');
    }

    public function reply(string $id): Response
    {
        $user = $this->requireUser();
        $ticket = Database::first('SELECT * FROM support_tickets WHERE id = :id AND user_id = :uid', [
            'id' => (int) $id,
            'uid' => $user['id'],
        ]);
        if ($ticket === null || $ticket['status'] === 'closed') {
            Session::flash('danger', 'That ticket is closed.');
            return $this->redirect('/support');
        }
        try {
            $data = $this->validate(['message' => 'required|min:2|max:5000']);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        Database::transaction(function () use ($ticket, $user, $data): void {
            Database::insert('support_messages', [
                'ticket_id' => (int) $ticket['id'],
                'user_id' => (int) $user['id'],
                'is_staff' => 0,
                'body' => (string) $data['message'],
                'created_at' => now(),
            ]);
            Database::update('support_tickets', [
                'status' => 'open',
                'last_reply_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $ticket['id']]);
        });

        Session::flash('success', 'Reply sent.');
        return $this->redirect('/support/' . $ticket['id']);
    }

    public function close(string $id): Response
    {
        $user = $this->requireUser();
        Database::execute(
            "UPDATE support_tickets SET status = 'closed', updated_at = :now WHERE id = :id AND user_id = :uid",
            ['now' => now(), 'id' => (int) $id, 'uid' => $user['id']]
        );
        Session::flash('success', 'Ticket closed.');
        return $this->redirect('/support');
    }
}
