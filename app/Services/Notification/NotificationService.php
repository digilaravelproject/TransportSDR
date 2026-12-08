<?php

namespace App\Services\Notification;

use App\Mail\SystemNotificationMail;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function __construct(private PushNotificationService $push) {}

    public function create(string $title, ?string $message = null, array $data = [], string $type = 'info', string $priority = 'medium') : Notification
    {
        $user = auth()->user();
        if (!$user) throw new \RuntimeException('A recipient is required for this notification.');
        return $this->sendToUser($user, $title, $message, $data, $type, $priority);
    }

    public function sendToUsers(iterable $users, string $title, ?string $message = null, array $data = [], string $type = 'info', string $priority = 'medium', ?string $eventKey = null): Collection
    {
        return collect($users)->map(fn (User $user) => $this->sendToUser($user, $title, $message, $data, $type, $priority, $eventKey));
    }

    public function sendToUser(User $user, string $title, ?string $message = null, array $data = [], string $type = 'info', string $priority = 'medium', ?string $eventKey = null): Notification
    {
        $notification = Notification::create([
            'tenant_id' => $user->tenant_id,
            'user_id'   => $user->id,
            'type'      => $type,
            'title'     => $title,
            'message'   => $message,
            'data'      => $data ?: null,
            'priority'  => $priority,
            'event_key' => $eventKey,
        ]);

        $delivery = ['stored' => 'sent', 'push' => [], 'email' => ['status' => 'skipped']];
        foreach ($user->deviceTokens()->where('is_active', true)->get() as $device) {
            try { $delivery['push'][] = $this->push->send($device, $title, $message ?? $title, array_merge($data, ['notification_id' => $notification->id, 'type' => $type])); }
            catch (\Throwable $e) { Log::warning('Push notification failed', ['notification_id' => $notification->id, 'error' => $e->getMessage()]); $delivery['push'][] = ['status' => 'failed']; }
        }
        if ($user->email) {
            try { Mail::to($user->email)->send(new SystemNotificationMail($title, $message ?? $title, $data)); $delivery['email'] = ['status' => 'sent']; }
            catch (\Throwable $e) { Log::warning('Notification email failed', ['notification_id' => $notification->id, 'error' => $e->getMessage()]); $delivery['email'] = ['status' => 'failed']; }
        }
        $notification->update(['delivery' => $delivery]);
        return $notification->refresh();
    }
}
