<?php
// "Forgot your password?" Step 1: ask for a link. Step 2 (?token=...): choose a new password.
require __DIR__ . '/lib.php';
require __DIR__ . '/ui.php';
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token     = is_string($_REQUEST['token'] ?? null) ? $_REQUEST['token'] : '';
$errors    = [];
$sent      = false;
$localLink = '';
$email     = '';
$account   = null;

try {
    if ($token !== '') {
        $stmt = $pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash = :hash AND expires_at > :now');
        $stmt->execute([':hash' => hash('sha256', $token), ':now' => date('Y-m-d H:i:s')]);
        $account = $stmt->fetch() ?: null;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_valid($_POST['csrf'] ?? null)) {
            $errors['form'] = 'This page expired. Try again.';
        } elseif ($token !== '' && $account) {
            $new = (string) ($_POST['new_password'] ?? '');
            if (!preg_match('/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/', $new)) {
                $errors['new_password'] = 'Start with a capital letter and use at least 8 characters, including a number and a symbol.';
            }
            if (($_POST['confirm_password'] ?? '') !== $new) {
                $errors['confirm_password'] = 'Passwords do not match.';
            }
            if (!$errors) {
                $pdo->beginTransaction();
                // Deleting the row first means a link can only ever be used once.
                $stmt = $pdo->prepare('DELETE FROM password_resets WHERE token_hash = :hash');
                $stmt->execute([':hash' => hash('sha256', $token)]);
                if ($stmt->rowCount() === 1) {
                    $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                    $stmt->execute([':hash' => password_hash($new, PASSWORD_DEFAULT), ':id' => $account['user_id']]);
                }
                $pdo->commit();
                redirect('login.php?reset=1');
            }
        } elseif ($token === '') {
            $email = trim((string) ($_POST['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Enter a valid email address, like example@gmail.com.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT u.id, u.email, r.created_at AS last_request FROM users u
                     LEFT JOIN password_resets r ON r.user_id = u.id WHERE u.email = :email'
                );
                $stmt->execute([':email' => $email]);
                $user    = $stmt->fetch();
                $appUrl  = rtrim((string) ($APP_URL ?? ''), '/');
                $isLocal = $appUrl === '' && is_this_computer();
                $tooSoon = $user && $user['last_request'] && !$isLocal && strtotime($user['last_request']) > time() - 60;

                if ($user && !$tooSoon && ($appUrl !== '' || $isLocal)) {
                    $raw  = bin2hex(random_bytes(32));
                    $stmt = $pdo->prepare('REPLACE INTO password_resets (user_id, token_hash, created_at, expires_at) VALUES (:id, :hash, :now, :exp)');
                    $stmt->execute([
                        ':id' => $user['id'], ':hash' => hash('sha256', $raw),
                        ':now' => date('Y-m-d H:i:s'), ':exp' => date('Y-m-d H:i:s', time() + 3600),
                    ]);
                    if ($isLocal) {
                        $localLink = 'reset_password.php?token=' . $raw;
                    } else {
                        $ok = @mail(
                            $user['email'],
                            'Reset your Hireswipe password',
                            "Open this link to choose a new password. It works once, for one hour:\r\n\r\n"
                                . $appUrl . '/reset_password.php?token=' . $raw
                                . "\r\n\r\nIf you did not ask for this, ignore this email. Your password has not changed.",
                            ['From' => $MAIL_FROM ?? 'no-reply@example.com', 'Content-Type' => 'text/plain; charset=utf-8']
                        );
                        if (!$ok) {
                            error_log('reset_password.php: the server could not send email.');
                        }
                    }
                } elseif ($appUrl === '' && !$isLocal) {
                    error_log('reset_password.php: set $APP_URL in db.php so reset links can be emailed.');
                }
                $sent = true;   // Same answer whether or not the account exists.
            }
        }
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('reset_password.php: ' . $ex->getMessage());
    $errors['form'] = 'Password reset is not set up yet. Import database/upgrade.sql, then try again.';
}

ui_head('Reset password', 'bare');
?>
<div class="auth">
  <main class="auth-form">
    <?php ui_brand('login.php'); ?>
    <div class="auth-inner">
      <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

      <?php if ($token !== '' && $account): ?>
        <h1>Choose a new password</h1>
        <p class="lead">You'll use it the next time you sign in.</p>
        <form method="POST" action="reset_password.php" novalidate>
          <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
          <div class="field"><label for="new_password">New password</label>
            <div class="reveal"><input type="password" id="new_password" name="new_password" autocomplete="new-password"></div>
            <div class="hint">Start with a capital letter and use at least 8 characters, including a number and a symbol.</div>
            <?= isset($errors['new_password']) ? '<div class="err">This password doesn\'t meet the rule above.</div>' : '' ?></div>
          <div class="field"><label for="confirm_password">Confirm new password</label>
            <div class="reveal"><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"></div><?= field_error($errors, 'confirm_password') ?></div>
          <button class="btn btn-main btn-block" type="submit">Change password</button>
        </form>

      <?php elseif ($token !== ''): ?>
        <h1>This link has expired</h1>
        <p class="lead">Reset links work once, for one hour. Ask for a new one.</p>
        <a class="btn btn-main btn-block" href="reset_password.php">Get a new link</a>

      <?php elseif ($sent): ?>
        <h1>Check your email</h1>
        <p class="lead">If <?= e($email) ?> has an account, a reset link is on its way. It works for one hour.</p>
        <?php if ($localLink !== ''): ?>
          <div class="flash success">You're running Hireswipe on your own computer, so no email was sent. Use this instead:</div>
          <a class="btn btn-main btn-block" href="<?= e($localLink) ?>">Choose a new password</a>
        <?php endif; ?>

      <?php else: ?>
        <h1>Reset password</h1>
        <p class="lead">Enter your email and we'll send you a link.</p>
        <form method="POST" action="reset_password.php" novalidate>
          <?= csrf_field() ?>
          <div class="field"><label for="email">Email</label>
            <input type="email" id="email" name="email" autocomplete="email" value="<?= e($email) ?>" placeholder="you@company.com"><?= field_error($errors, 'email') ?></div>
          <button class="btn btn-main btn-block" type="submit">Send reset link</button>
        </form>
      <?php endif; ?>
      <p class="after"><a class="text-link" href="login.php">Back to sign in</a></p>
    </div>
  </main>
  <div class="wall" aria-hidden="true"><?= str_replace('class="art"', 'class="art play"', ui_art('A fresh start', 6, 7)) ?></div>
</div>
<?php ui_foot();
