# Sequenzy notifications for Laravel

Deliver a Laravel 12 or 13 notification through the [Sequenzy](https://www.sequenzy.com) transactional API. Install the tagged GitHub package from your Laravel project.

```sh
composer config repositories.sequenzy vcs https://github.com/Sequenzy/laravel-channel
composer require sequenzy/laravel-channel:^1.0
```

In `config/services.php` add this entry. Set both variables through your deployment secrets. Use a verified sender and a key with transactional send access.

```php
'sequenzy' => [
    'key' => env('SEQUENZY_API_KEY'),
    'from' => env('SEQUENZY_FROM'),
],
```

Create a notification with `php artisan make:notification WorkspaceReady`. Replace its via method and add toSequenzy.

```php
public function via(object $notifiable): array
{
    return [\Sequenzy\Laravel\SequenzyChannel::class];
}

public function toSequenzy(object $notifiable): array
{
    return [
        'subject' => 'Workspace ready',
        'html' => '<p>Your workspace is ready.</p>',
        'replyTo' => 'support@example.com', // optional
    ];
}
```

Send with `$user->notify(new WorkspaceReady());` using your notification namespace. The channel resolves the standard mail route. Use one bare email address. A missing route skips delivery. Escape user data before including it in HTML. Attachments and other fields are unsupported.

Laravel resolves the channel through its container. A notification ID and recipient produce a stable idempotency key for queue retries. Keep the payload stable across retries and use a new notification for each intentional send. HTTP errors and timeouts throw RuntimeException. The client never follows redirects.

Run `composer install` and `composer test` to test with a fake HTTP client. See the [API documentation](https://docs.sequenzy.com).
