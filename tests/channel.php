<?php

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Http\Client\Factory;
use Illuminate\Notifications\Notification;
use Sequenzy\Laravel\SequenzyChannel;
use Illuminate\Contracts\Config\Repository;

function check(bool $ok): void {
    if (!$ok) throw new Exception('Unexpected result');
}

$config = new class implements Repository {
    public function get($key, $default = null) { return str_ends_with($key, '.key') ? 'fake' : 'from@example.org'; }
    public function has($key) { return true; }
    public function all() { return []; }
    public function set($key, $value = null) {}
    public function prepend($key, $value) {}
    public function push($key, $value) {}
};
$user = new class {
    public $email = 'to@example.org';
    public function routeNotificationFor($channel, $notification) { check($channel === 'mail'); return $this->email; }
};
$notification = new class extends Notification {
    public function toSequenzy($user) { return ['subject'=>'Welcome', 'html'=>'<p>Hello</p>', 'replyTo'=>'help@example.org']; }
};
$notification->id = 'notification-1';
$http = new Factory();
$http->preventStrayRequests();
$keys = [];
$http->fake(function ($request, $options) use (&$keys) {
    check($request->url() === 'https://api.sequenzy.com/api/v1/transactional/send');
    check($request->hasHeader('Authorization', 'Bearer fake') && !$options['allow_redirects']);
    check($request['body'] === '<p>Hello</p>' && $request['to'] === 'to@example.org' && $request['replyTo'] === 'help@example.org');
    $keys[] = $request->header('Idempotency-Key')[0];
    return match(count($keys)) {
        1 => Factory::response('private', 503),
        2 => Factory::response('private', 302),
        3 => Factory::response(['success' => false], 200),
        default => Factory::response(['success' => true, 'emailSendId' => 'id'], 200),
    };
});
$channel = new SequenzyChannel($http, $config);
foreach ([503,302,200] as $status) {
    try { $channel->send($user, $notification); throw new Exception('Expected failure'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), (string)$status) && !str_contains($e->getMessage(), 'private')); }
}
$channel->send($user, $notification);
$user->email = false;
$channel->send($user, $notification);
$user->email = null;
$channel->send($user, $notification);
$user->email = ['a@example.org'];
try { $channel->send($user, $notification); throw new Exception('Expected invalid route'); }
catch (InvalidArgumentException $e) {}
check(count($keys) === 4 && count(array_unique($keys)) === 1);
echo "Laravel channel checks passed\n";
