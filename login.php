<?php
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';
require __DIR__ . '/ui.php';

$error      = '';
$emailError = '';
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Email must look like example@gmail.com
    if ($email === '') {
        $emailError = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $emailError = 'Enter a valid email address, like example@gmail.com.';
    }

    // Password: starts with an uppercase letter, has a number, has a special symbol, 8+ chars
    $passwordPattern = '/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/';
    if ($password === '') {
        $passwordError = 'Enter your password.';
    } elseif (!preg_match($passwordPattern, $password)) {
        $passwordError = 'Password must start with a capital letter and include a number and a special symbol (min 8 characters).';
    }

    if ($emailError === '' && $passwordError === '') {
        $stmt = $pdo->prepare('SELECT id, email, password_hash, role FROM users WHERE email = :email');
        $stmt->bindValue(':email', $email, PDO::PARAM_STR);
        $stmt->execute();
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = "That email or password doesn't match our records.";
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];
            session_write_close();

            header('Location: ' . ($user['role'] === 'employer' ? 'employer_dashboard.php' : 'employee_dashboard.php'));
            exit;
        }
    }
}

ui_head('Sign in', 'bare');
?>
<div class="auth">
  <main class="auth-form">
    <?php ui_brand('login.php'); ?>
    <div class="auth-inner">
      <h1>Sign in</h1>
      <p class="lead">Pick up where you left off.</p>

      <?php if (isset($_GET['registered'])): ?><div class="flash success">Account created. Sign in to open it.</div><?php endif; ?>
      <?php if (isset($_GET['reset'])): ?><div class="flash success">Password changed. Sign in with the new one.</div><?php endif; ?>
      <?php if ($error): ?><div class="flash error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

      <form method="POST" action="login.php" id="loginForm" novalidate>
        <div class="field">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" autocomplete="email" placeholder="you@company.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" aria-describedby="emailError" required>
          <div class="err" id="emailError"><?= htmlspecialchars($emailError) ?></div>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="reveal"><input type="password" id="password" name="password" autocomplete="current-password" aria-describedby="passwordError" required></div>
          <div class="err" id="passwordError"><?= htmlspecialchars($passwordError) ?></div>
        </div>
        <button type="submit" class="btn btn-main btn-block">Sign in</button>
      </form>
      <p class="after"><a class="text-link" href="reset_password.php">Forgot your password?</a></p>

      <div class="auth-alt">
        <p>New to Hireswipe?</p>
        <div class="pair">
          <a class="btn btn-line" href="signup.php?role=employer">I'm hiring</a>
          <a class="btn btn-line" href="signup.php?role=employee">I want a job</a>
        </div>
      </div>
    </div>
  </main>
  <div class="wall" aria-hidden="true">
    <?= str_replace('class="art"', 'class="art play"', ui_art('Swipe your next hire', 6, 7)) ?>
    <p class="wall-note">Your next hire is one swipe away.</p>
  </div>
</div>
  <script>
    const form          = document.getElementById('loginForm');
    const emailInput    = document.getElementById('email');
    const passwordInput = document.getElementById('password');
    const emailError    = document.getElementById('emailError');
    const passwordError = document.getElementById('passwordError');

    // Same rule as the PHP side: starts with a capital letter,
    // has a number, has a special symbol, 8+ characters.
    const passwordPattern = /^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/;

    function setFieldState(input, errorEl, isValid, message) {
      if (isValid) {
        input.classList.remove('invalid');
        errorEl.textContent = '';
      } else {
        input.classList.add('invalid');
        errorEl.textContent = message;
      }
    }

    function validateEmail() {
      const value = emailInput.value.trim();
      if (value === '') {
        setFieldState(emailInput, emailError, false, 'Enter your email address.');
        return false;
      }
      const isValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
      setFieldState(emailInput, emailError, isValid, 'Enter a valid email address, like example@gmail.com.');
      return isValid;
    }

    function validatePassword() {
      const value = passwordInput.value;
      if (value === '') {
        setFieldState(passwordInput, passwordError, false, 'Enter your password.');
        return false;
      }
      const isValid = passwordPattern.test(value);
      setFieldState(
        passwordInput,
        passwordError,
        isValid,
        'Password must start with a capital letter and include a number and a special symbol (min 8 characters).'
      );
      return isValid;
    }

    emailInput.addEventListener('blur', validateEmail);
    passwordInput.addEventListener('blur', validatePassword);

    form.addEventListener('submit', function (e) {
      const emailOk    = validateEmail();
      const passwordOk = validatePassword();
      if (!emailOk || !passwordOk) {
        e.preventDefault();
      }
    });
  </script>

<?php ui_foot();
