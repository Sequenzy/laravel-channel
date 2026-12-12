<?php

declare(strict_types=1);

namespace Sequenzy\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;
use RuntimeException;

final class SequenzyChannel
{
    public function __construct(private Factory $http, private Repository $config) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $to = $notifiable->routeNotificationFor('mail', $notification);
        if (!$to) {
            return;
        }
        $key = $this->config->get('services.sequenzy.key');
        $from = $this->config->get('services.sequenzy.from');
        if (!is_string($key) || trim($key) === '' || !is_string($from) || trim($from) === '') {
            throw new InvalidArgumentException('Configure services.sequenzy.key and services.sequenzy.from.');
        }
        $mail = $notification->toSequenzy($notifiable);
        if (!is_string($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)
            || !is_array($mail) || array_diff_key($mail, array_flip(['subject', 'html', 'replyTo']))
            || !is_string($mail['subject'] ?? null) || trim($mail['subject']) === ''
            || !is_string($mail['html'] ?? null) || trim($mail['html']) === ''
            || (isset($mail['replyTo']) && (!is_string($mail['replyTo']) || !filter_var($mail['replyTo'], FILTER_VALIDATE_EMAIL)))) {
            throw new InvalidArgumentException('Expected one mail address, subject, html and optional replyTo.');
        }
        $payload = ['from' => $from, 'to' => $to, 'subject' => $mail['subject'], 'body' => $mail['html']];
        if (isset($mail['replyTo'])) {
            $payload['replyTo'] = $mail['replyTo'];
        }
        $request = $this->http->withToken(trim($key))->acceptJson()->withoutRedirecting()->timeout(10);
        if ($notification->id) {
            $request->withHeaders(['Idempotency-Key' => 'laravel-'.hash('sha256', $notification->id."\0".$to)]);
        }
        try {
            $response = $request->post('https://api.sequenzy.com/api/v1/transactional/send', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Sequenzy connection failed.');
        }
        if (!$response->successful() || $response->json("success") !== true || !$response->json("emailSendId")) {
            throw new RuntimeException('Sequenzy rejected the notification (HTTP '.$response->status().').');
        }
    }
}
