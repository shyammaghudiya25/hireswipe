<?php
require __DIR__ . '/compat.php';
require __DIR__ . '/session.php';
require __DIR__ . '/db.php';
require __DIR__ . '/ui.php';

// Which kind of account: ?role=employer or ?role=employee
$role = $_GET['role'] ?? $_POST['role'] ?? 'employer';
if (!in_array($role, ['employer', 'employee'], true)) {
    $role = 'employer';
}
$isEmployer = ($role === 'employer');

$employmentTypes = [
    'full_time'  => 'Full-time',
    'part_time'  => 'Part-time',
    'contract'   => 'Contract',
    'internship' => 'Internship',
    'freelance'  => 'Freelance',
    'remote'     => 'Remote',
];

$errors = [];
$old    = $_POST;

function old($key) {
    global $old;
    return htmlspecialchars($old[$key] ?? '');
}
function err($key) {
    global $errors;
    return isset($errors[$key])
        ? '<div class="err">' . htmlspecialchars($errors[$key]) . '</div>'
        : '';
}

/** Validates and stores an uploaded profile picture. Returns its relative URL, or null (with $error set). */
function save_profile_picture(array $file, ?string &$error): ?string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The image could not be uploaded. Try a smaller file.';
        return null;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'The image must be 2 MB or smaller.';
        return null;
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $info    = @getimagesize($file['tmp_name']);
    if (!$info || !isset($allowed[$info[2]])) {
        $error = 'Use a JPG, PNG or WebP image.';
        return null;
    }
    $dir = __DIR__ . '/uploads/profiles';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $error = 'The server cannot save images yet (uploads/profiles is not writable).';
        return null;
    }
    // Random name + extension chosen from the detected image type, never from the upload.
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$info[2]];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The server cannot save images yet (uploads/profiles is not writable).';
        return null;
    }
    return 'uploads/profiles/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $location = trim($_POST['location'] ?? '');

    // Email
    if ($email === '') {
        $errors['email'] = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, like example@gmail.com.';
    }

    // Password: starts with a capital letter, has a number, has a special symbol, 8+ chars
    if ($password === '') {
        $errors['password'] = 'Enter a password.';
    } elseif (!preg_match('/^[A-Z](?=.*[0-9])(?=.*[\W_]).{7,}$/', $password)) {
        $errors['password'] = 'Password must start with a capital letter and include a number and a special symbol (min 8 characters).';
    }

    if ($confirm !== $password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if ($location === '') {
        $errors['location'] = 'Enter your location.';
    }

    if ($isEmployer) {
        $companyName    = trim($_POST['company_name'] ?? '');
        $industry       = trim($_POST['industry'] ?? '');
        $position       = trim($_POST['position'] ?? '');
        $employmentType = $_POST['employment_type'] ?? '';
        $salaryMin      = trim($_POST['salary_min'] ?? '');
        $salaryMax      = trim($_POST['salary_max'] ?? '');

        if ($companyName === '') $errors['company_name'] = 'Enter your company name.';
        if ($industry === '')    $errors['industry']     = 'Enter your industry.';
        if ($position === '')    $errors['position']     = 'Enter the position you are hiring for.';
        if (!isset($employmentTypes[$employmentType])) {
            $errors['employment_type'] = 'Choose an employment type.';
        }
        if ($salaryMin !== '' && !is_numeric($salaryMin)) $errors['salary_min'] = 'Enter a number.';
        if ($salaryMax !== '' && !is_numeric($salaryMax)) $errors['salary_max'] = 'Enter a number.';
        if (!isset($errors['salary_min']) && !isset($errors['salary_max'])
            && $salaryMin !== '' && $salaryMax !== '' && (float)$salaryMax < (float)$salaryMin) {
            $errors['salary_max'] = 'Maximum salary must be at least the minimum.';
        }
    } else {
        $fullName = trim($_POST['full_name'] ?? '');
        $dob      = trim($_POST['date_of_birth'] ?? '');
        $industry = trim($_POST['industry'] ?? '');

        $qualification  = trim($_POST['qualification'] ?? '');
        $experience     = trim($_POST['experience_years'] ?? '');
        $expectedSalary = trim($_POST['expected_salary'] ?? '');
        $skillsRaw      = trim($_POST['skills'] ?? '');

        if ($fullName === '') $errors['full_name'] = 'Enter your full name.';

        if ($experience === '') $experience = '0';
        if (!is_numeric($experience) || (float) $experience < 0 || (float) $experience > 60) {
            $errors['experience_years'] = 'Enter your years of experience (0 to 60).';
        }
        if ($expectedSalary !== '' && (!is_numeric($expectedSalary) || (float) $expectedSalary < 0)) {
            $errors['expected_salary'] = 'Enter a number.';
        }

        // "PHP, MySQL, Laravel" -> ["PHP","MySQL","Laravel"]
        $skills = [];
        foreach (explode(',', $skillsRaw) as $skill) {
            $skill = mb_substr(trim($skill), 0, 40);
            if ($skill !== '' && !in_array($skill, $skills, true)) {
                $skills[] = $skill;
            }
        }
        $skills = array_slice($skills, 0, 15);

        $dobDate = DateTime::createFromFormat('Y-m-d', $dob);
        if (!$dobDate || $dobDate->format('Y-m-d') !== $dob) {
            $errors['date_of_birth'] = 'Enter your date of birth.';
        } elseif ($dobDate->diff(new DateTime('today'))->y < 18) {
            $errors['date_of_birth'] = 'You must be at least 18 years old.';
        }
    }

    $pictureUrl = null;
    if (!$errors && !$isEmployer && isset($_FILES['picture']) && $_FILES['picture']['error'] !== UPLOAD_ERR_NO_FILE) {
        $pictureError = null;
        $pictureUrl   = save_profile_picture($_FILES['picture'], $pictureError);
        if ($pictureUrl === null) {
            $errors['picture'] = $pictureError;
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO users (email, password_hash, role, is_verified)
                 VALUES (:email, :hash, :role, 1)'
            );
            $stmt->execute([
                ':email' => $email,
                ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                ':role'  => $role,
            ]);
            $userId = (int) $pdo->lastInsertId();

            if ($isEmployer) {
                $stmt = $pdo->prepare(
                    'INSERT INTO employers
                        (user_id, company_name, location, industry, position, employment_type, salary_min, salary_max, job_details)
                     VALUES
                        (:uid, :company, :location, :industry, :position, :etype, :smin, :smax, :details)'
                );
                $stmt->execute([
                    ':uid'      => $userId,
                    ':company'  => $companyName,
                    ':location' => $location,
                    ':industry' => $industry,
                    ':position' => $position,
                    ':etype'    => $employmentType,
                    ':smin'     => $salaryMin === '' ? null : $salaryMin,
                    ':smax'     => $salaryMax === '' ? null : $salaryMax,
                    ':details'  => '{}',
                ]);

                // The role entered here is their first job post.
                $stmt = $pdo->prepare(
                    'INSERT INTO job_posts (employer_user_id, title, location, industry, employment_type, salary_min, salary_max)
                     VALUES (:uid, :title, :location, :industry, :etype, :smin, :smax)'
                );
                $stmt->execute([
                    ':uid'      => $userId,
                    ':title'    => $position,
                    ':location' => $location,
                    ':industry' => $industry,
                    ':etype'    => $employmentType,
                    ':smin'     => $salaryMin === '' ? null : $salaryMin,
                    ':smax'     => $salaryMax === '' ? null : $salaryMax,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO employees
                        (user_id, full_name, date_of_birth, location, qualification, experience_years,
                         expected_salary, industries, skills, picture_url)
                     VALUES
                        (:uid, :name, :dob, :location, :qualification, :experience,
                         :salary, :industries, :skills, :picture)'
                );
                $stmt->execute([
                    ':uid'           => $userId,
                    ':name'          => $fullName,
                    ':dob'           => $dob,
                    ':location'      => $location,
                    ':qualification' => $qualification === '' ? null : $qualification,
                    ':experience'    => $experience,
                    ':salary'        => $expectedSalary === '' ? null : $expectedSalary,
                    ':industries'    => json_encode($industry === '' ? [] : [$industry], JSON_UNESCAPED_UNICODE),
                    ':skills'        => json_encode($skills, JSON_UNESCAPED_UNICODE),
                    ':picture'       => $pictureUrl,
                ]);
            }

            $pdo->commit();
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($pictureUrl) {
                @unlink(__DIR__ . '/' . $pictureUrl);
            }
            if ($e->getCode() === '23000') {
                $errors['email'] = 'An account with this email already exists.';
            } else {
                error_log('signup.php: ' . $e->getMessage());
                $errors['form'] = 'Your account was not created because of a database problem. Open check.php on this computer to see what is missing.';
            }
        }
    }
}

ui_head('Create your account', 'bare');
?>
<div class="auth signup">
  <main class="auth-form">
    <?php ui_brand('login.php'); ?>
    <div class="auth-inner">
      <h1>Create your account</h1>
      <p class="lead"><?= $isEmployer ? 'Tell us about your company and the first role you want to fill.' : 'Your name turns into your own artwork. Employers see this card.' ?></p>

      <nav class="roles" aria-label="Account type">
        <a href="signup.php?role=employer" <?= $isEmployer ? 'aria-current="page"' : '' ?>>I'm hiring</a>
        <a href="signup.php?role=employee" <?= !$isEmployer ? 'aria-current="page"' : '' ?>>I want a job</a>
      </nav>

      <?php if (isset($errors['form'])): ?><div class="flash error" role="alert"><?= htmlspecialchars($errors['form']) ?></div><?php endif; ?>

      <form method="POST" action="signup.php?role=<?= $role ?>" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="role" value="<?= $role ?>">
      <div class="form-grid">
        <?php if ($isEmployer): ?>
          <div class="field full">
            <label for="company_name">Company name</label>
            <input type="text" id="company_name" name="company_name" value="<?= old('company_name') ?>" placeholder="Acme Pvt Ltd">
            <?= err('company_name') ?>
          </div>
          <div class="field">
            <label for="industry">Industry</label>
            <input type="text" id="industry" name="industry" value="<?= old('industry') ?>" placeholder="Software">
            <?= err('industry') ?>
          </div>
          <div class="field">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" value="<?= old('location') ?>" placeholder="Ahmedabad, India">
            <?= err('location') ?>
          </div>
          <div class="field">
            <label for="position">Position hiring for</label>
            <input type="text" id="position" name="position" value="<?= old('position') ?>" placeholder="Backend Developer">
            <?= err('position') ?>
          </div>
          <div class="field">
            <label for="employment_type">Employment type</label>
            <select id="employment_type" name="employment_type">
              <option value="">Choose...</option>
              <?php foreach ($employmentTypes as $value => $label): ?>
                <option value="<?= $value ?>" <?= (($old['employment_type'] ?? '') === $value) ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
            <?= err('employment_type') ?>
          </div>
          <div class="field">
            <label for="salary_min">Salary min <span class="opt">(optional)</span></label>
            <input type="text" id="salary_min" inputmode="decimal" name="salary_min" value="<?= old('salary_min') ?>" placeholder="300000">
            <?= err('salary_min') ?>
          </div>
          <div class="field">
            <label for="salary_max">Salary max <span class="opt">(optional)</span></label>
            <input type="text" id="salary_max" inputmode="decimal" name="salary_max" value="<?= old('salary_max') ?>" placeholder="600000">
            <?= err('salary_max') ?>
          </div>
        <?php else: ?>
          <div class="field full">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" value="<?= old('full_name') ?>" placeholder="Your full name">
            <?= err('full_name') ?>
          </div>
          <div class="field">
            <label for="date_of_birth">Date of birth</label>
            <input type="date" id="date_of_birth" name="date_of_birth" value="<?= old('date_of_birth') ?>">
            <?= err('date_of_birth') ?>
          </div>
          <div class="field">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" value="<?= old('location') ?>" placeholder="Ahmedabad, India">
            <?= err('location') ?>
          </div>
          <div class="field">
            <label for="industry">Preferred industry <span class="opt">(optional)</span></label>
            <input type="text" id="industry" name="industry" value="<?= old('industry') ?>" placeholder="Software">
          </div>
          <div class="field">
            <label for="qualification">Qualification <span class="opt">(optional)</span></label>
            <input type="text" id="qualification" name="qualification" value="<?= old('qualification') ?>" placeholder="B.Tech Computer Science">
            <?= err('qualification') ?>
          </div>
          <div class="field">
            <label for="experience_years">Experience (years)</label>
            <input type="text" id="experience_years" inputmode="decimal" name="experience_years" value="<?= old('experience_years') ?>" placeholder="0">
            <?= err('experience_years') ?>
          </div>
          <div class="field">
            <label for="expected_salary">Expected salary <span class="opt">(₹, optional)</span></label>
            <input type="text" id="expected_salary" inputmode="decimal" name="expected_salary" value="<?= old('expected_salary') ?>" placeholder="600000">
            <?= err('expected_salary') ?>
          </div>
          <div class="field full">
            <label for="skills">Skills <span class="opt">(separate with commas, optional)</span></label>
            <input type="text" id="skills" name="skills" value="<?= old('skills') ?>" placeholder="PHP, MySQL, Laravel">
          </div>
          <div class="field full">
            <label for="picture">Photo <span class="opt">(JPG, PNG or WebP, up to 2 MB, optional)</span></label>
            <input type="file" id="picture" name="picture" accept="image/jpeg,image/png,image/webp">
            <?= err('picture') ?>
          </div>
        <?php endif; ?>

        <h2 class="full form-section">Your sign-in details</h2>
        <div class="field full">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" autocomplete="email" value="<?= old('email') ?>" placeholder="you@company.com">
          <?= err('email') ?>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <div class="reveal"><input type="password" id="password" name="password" autocomplete="new-password"></div>
          <?= err('password') ?>
        </div>
        <div class="field">
          <label for="confirm_password">Confirm password</label>
          <div class="reveal"><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password"></div>
          <?= err('confirm_password') ?>
        </div>
        <div class="field full">
          <div class="hint">Start with a capital letter and use at least 8 characters, including a number and a symbol.</div>
        </div>
      </div>

      <button type="submit" class="btn btn-main btn-block">Create account</button>
      </form>
      <p class="after">Already have an account? <a class="text-link" href="login.php">Sign in</a></p>
    </div>
  </main>
  <div class="wall" aria-hidden="true">
    <?= str_replace('class="art"', 'class="art play"', ui_art($isEmployer ? 'We are hiring' : 'Hello employers', 6, 7)) ?>
    <?php if ($isEmployer): ui_card(ui_sample_card()); else: ui_card([
        'name' => 'Your name', 'qual' => 'Your qualification', 'exp' => 'Fresher', 'pay' => 'Not specified',
        'location' => 'Your city', 'industry' => 'Any', 'skills' => [],
    ], '', 'data-live-card'); endif; ?>
  </div>
</div>
<?php ui_foot();
