<?php

declare(strict_types=1);

use EugeneErg\Auths\Exceptions\VerificationFailedException;
use Example\App;
use Example\Origin;

require __DIR__ . '/../src/bootstrap.php';

/** @var App $app */
$server = array_filter($_SERVER, is_string(...));
$path = parse_url($server['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$isPost = ($server['REQUEST_METHOD'] ?? '') === 'POST';
$isHttps = ($server['HTTPS'] ?? '') !== '';

if ($path === '/telegram' && $isPost) {
    $secret = getenv('TELEGRAM_WEBHOOK_SECRET');

    // without this check anybody could sign in as anybody
    if ($secret === false
        || $secret === ''
        || !hash_equals($secret, $server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')
    ) {
        http_response_code(403);

        exit;
    }

    $update = json_decode((string) file_get_contents('php://input'), true);
    $outcome = $app->handleUpdate(is_array($update) ? $update : []);

    if ($outcome?->exception !== null) {
        error_log($outcome->exception->getMessage());
    }

    exit;
}

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => $isHttps]);

if ($path === '/finish' && $isPost) {
    header('Content-Type: application/json');
    $token = $_COOKIE['sign_in'] ?? '';

    try {
        $user = $app->finishSignIn(is_string($token) ? $token : '');
    } catch (VerificationFailedException) {
        exit(json_encode(['state' => 'failed'], JSON_THROW_ON_ERROR));
    }

    if ($user !== null) {
        session_regenerate_id(true);
        $_SESSION['user'] = $user->value;
        setcookie('sign_in', '', ['expires' => 1, 'path' => '/']);
    }

    exit(json_encode(['state' => $user === null ? 'waiting' : 'done'], JSON_THROW_ON_ERROR));
}

$user = $_SESSION['user'] ?? null;
$started = null;
$link = '';

if ($path === '/sign-in' && $isPost) {
    $started = $app->startSignIn(Origin::describe($server['HTTP_USER_AGENT'] ?? '', $server['REMOTE_ADDR'] ?? ''));
    setcookie('sign_in', $started->browserToken, [
        'expires' => $started->expiresAt->getTimestamp(),
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    $link = 'https://t.me/' . rawurlencode(getenv('TELEGRAM_BOT') ?: 'your_bot') . '?start=' . $started->code;
}

?>
<!DOCTYPE html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>Sign in by Telegram</title>
<?php if (is_string($user)) { ?>
    <p>You are signed in as <?php echo htmlspecialchars($user); ?>.</p>
<?php } elseif ($started !== null) { ?>
    <p><a href="<?php echo htmlspecialchars($link); ?>" target="_blank">Open the bot</a> and press Start,
        or send it this code: <b><?php echo htmlspecialchars(implode('-', str_split($started->code, 4))); ?></b></p>
    <p id="state">Waiting for your answer in the bot…</p>
    <script>
        const timer = setInterval(async () => {
            const {state} = await (await fetch('/finish', {method: 'POST'})).json();
            if (state === 'waiting') return;
            clearInterval(timer);
            if (state === 'done') location.href = '/';
            else document.getElementById('state').textContent = 'The code has expired. Reload the page.';
        }, 2000);
    </script>
<?php } else { ?>
    <form method="post" action="/sign-in"><button>Sign in by Telegram</button></form>
<?php } ?>
</html>
