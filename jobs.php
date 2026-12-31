<?php
require __DIR__ . '/layout.php';

$uid        = require_employer();
$types      = employment_types();
$currencies = ['INR', 'USD', 'EUR', 'GBP', 'AED'];
$errors     = [];
$setupError = '';
$jobs       = [];

$form = [
    'id' => 0, 'title' => '', 'industry' => '', 'location' => '', 'employment_type' => '',
    'salary_min' => '', 'salary_max' => '', 'salary_currency' => 'INR',
    'skills' => '', 'description' => '', 'status' => 'open',
];

const SETUP_MESSAGE = 'Job posts need a database update. Import database/upgrade.sql, then reload this page.';

// ---------------------------------------------------------------- actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('jobs.php');
    }

    $action = $_POST['action'] ?? '';
    $jobId  = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'save') {
            $form = [
                'id'              => $jobId,
                'title'           => trim($_POST['title'] ?? ''),
                'industry'        => trim($_POST['industry'] ?? ''),
                'location'        => trim($_POST['location'] ?? ''),
                'employment_type' => $_POST['employment_type'] ?? '',
                'salary_min'      => trim($_POST['salary_min'] ?? ''),
                'salary_max'      => trim($_POST['salary_max'] ?? ''),
                'salary_currency' => $_POST['salary_currency'] ?? 'INR',
                'skills'          => trim($_POST['skills'] ?? ''),
                'description'     => trim($_POST['description'] ?? ''),
                'status'          => ($_POST['status'] ?? 'open') === 'closed' ? 'closed' : 'open',
            ];

            if ($form['title'] === '' || mb_strlen($form['title']) > 150)       $errors['title'] = 'Enter a job title (up to 150 characters).';
            if ($form['industry'] === '' || mb_strlen($form['industry']) > 100) $errors['industry'] = 'Enter an industry.';
            if ($form['location'] === '' || mb_strlen($form['location']) > 255) $errors['location'] = 'Enter a location.';
            if (!isset($types[$form['employment_type']]))                       $errors['employment_type'] = 'Choose an employment type.';
            if (!in_array($form['salary_currency'], $currencies, true))         $form['salary_currency'] = 'INR';

            foreach (['salary_min', 'salary_max'] as $key) {
                if ($form[$key] !== '' && (!is_numeric($form[$key]) || (float) $form[$key] < 0)) {
                    $errors[$key] = 'Enter a number.';
                }
            }
            if (!isset($errors['salary_min']) && !isset($errors['salary_max'])
                && $form['salary_min'] !== '' && $form['salary_max'] !== ''
                && (float) $form['salary_max'] < (float) $form['salary_min']) {
                $errors['salary_max'] = 'Maximum must be at least the minimum.';
            }
            if (mb_strlen($form['description']) > 5000) $errors['description'] = 'Keep the description under 5000 characters.';

            if (!$errors) {
                $values = [
                    ':title'    => $form['title'],
                    ':industry' => $form['industry'],
                    ':location' => $form['location'],
                    ':etype'    => $form['employment_type'],
                    ':smin'     => $form['salary_min'] === '' ? null : $form['salary_min'],
                    ':smax'     => $form['salary_max'] === '' ? null : $form['salary_max'],
                    ':cur'      => $form['salary_currency'],
                    ':descr'    => $form['description'] === '' ? null : $form['description'],
                    ':skills'   => json_encode(parse_skills($form['skills']), JSON_UNESCAPED_UNICODE),
                    ':status'   => $form['status'],
                    ':uid'      => $uid,
                ];

                if ($jobId > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE job_posts SET title = :title, industry = :industry, location = :location,
                                employment_type = :etype, salary_min = :smin, salary_max = :smax, salary_currency = :cur,
                                description = :descr, skills = :skills, status = :status
                         WHERE id = :id AND employer_user_id = :uid'
                    );
                    $stmt->execute($values + [':id' => $jobId]);
                    flash_set('success', 'Job post updated.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO job_posts (employer_user_id, title, industry, location, employment_type, salary_min,
                                salary_max, salary_currency, description, skills, status)
                         VALUES (:uid, :title, :industry, :location, :etype, :smin, :smax, :cur, :descr, :skills, :status)'
                    );
                    $stmt->execute($values);
                    flash_set('success', 'Job post published.');
                }
                redirect('jobs.php');
            }
        } elseif ($action === 'toggle' && $jobId > 0) {
            $stmt = $pdo->prepare(
                "UPDATE job_posts SET status = IF(status = 'open', 'closed', 'open')
                 WHERE id = :id AND employer_user_id = :uid"
            );
            $stmt->execute([':id' => $jobId, ':uid' => $uid]);
            flash_set('success', 'Job post status changed.');
            redirect('jobs.php');
        } elseif ($action === 'delete' && $jobId > 0) {
            $stmt = $pdo->prepare('DELETE FROM job_posts WHERE id = :id AND employer_user_id = :uid');
            $stmt->execute([':id' => $jobId, ':uid' => $uid]);
            flash_set('success', 'Job post deleted.');
            redirect('jobs.php');
        }
    } catch (PDOException $ex) {
        error_log('jobs.php: ' . $ex->getMessage());
        $setupError = SETUP_MESSAGE;
    }
}

// ---------------------------------------------------------------- data for the page
try {
    // Load a post into the form when editing (?edit=ID) and the form was not just submitted.
    $editId = (int) ($_GET['edit'] ?? 0);
    if ($editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $stmt = $pdo->prepare('SELECT * FROM job_posts WHERE id = :id AND employer_user_id = :uid');
        $stmt->execute([':id' => $editId, ':uid' => $uid]);
        if ($row = $stmt->fetch()) {
            $form = [
                'id'              => (int) $row['id'],
                'title'           => $row['title'],
                'industry'        => $row['industry'],
                'location'        => $row['location'],
                'employment_type' => $row['employment_type'],
                'salary_min'      => $row['salary_min'] !== null ? rtrim(rtrim($row['salary_min'], '0'), '.') : '',
                'salary_max'      => $row['salary_max'] !== null ? rtrim(rtrim($row['salary_max'], '0'), '.') : '',
                'salary_currency' => $row['salary_currency'],
                'skills'          => implode(', ', json_list($row['skills'])),
                'description'     => (string) $row['description'],
                'status'          => $row['status'],
            ];
        }
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM job_posts WHERE employer_user_id = :uid
         ORDER BY (status = 'open') DESC, created_at DESC, id DESC"
    );
    $stmt->execute([':uid' => $uid]);
    $jobs = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('jobs.php: ' . $ex->getMessage());
    $setupError = SETUP_MESSAGE;
}

$ctx        = employer_context($pdo, $uid);
$industries = known_industries($pdo);
$isEditing  = $form['id'] > 0;
$openCount  = count(array_filter($jobs, fn($j) => $j['status'] === 'open'));

$showForm = $isEditing || $errors || !$jobs || isset($_GET['new']);

employer_open('Job posts', $ctx, 'jobs');
employer_title(
    $ctx,
    'Job posts',
    $jobs ? count($jobs) . ' post' . (count($jobs) === 1 ? '' : 's') . ', ' . $openCount . ' open' : '',
    (!$showForm || $isEditing) && !$setupError ? '<a class="btn btn-main" href="jobs.php?new=1#job-form">Post a job</a>' : ''
);
?>
  <?php flash_render(); ?>
  <?php if ($setupError): ?><div class="notice"><?= e($setupError) ?></div><?php endif; ?>

  <?php if (!$setupError || $jobs || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
  <div class="split <?= $showForm ? 'with-form' : '' ?>">
    <section class="panel rows" aria-label="Your job posts">
      <?php if (!$jobs): ?>
        <div class="blank"><h2>No job posts yet</h2><p>Fill in the form to publish your first job. You can close or edit it at any time.</p></div>
      <?php endif; ?>

      <?php foreach ($jobs as $j):
          $skills = json_list($j['skills']);
          $desc   = trim((string) $j['description']);
          $isOpen = $j['status'] === 'open';
      ?>
        <article class="row job <?= $isOpen ? '' : 'is-closed' ?>">
          <div class="job-art"><?= ui_art($j['title'], 2, 2) ?></div>
          <div>
          <div class="row-top">
            <div>
              <h3><?= e($j['title']) ?></h3>
              <div class="meta">
                <span><?= e($j['location']) ?></span>
                <span><?= e($j['industry']) ?></span>
                <span><?= e($types[$j['employment_type']] ?? $j['employment_type']) ?></span>
                <span>Posted <?= e(time_ago($j['created_at'])) ?></span>
              </div>
            </div>
            <span class="state <?= $isOpen ? 'open' : 'closed' ?>"><?= $isOpen ? 'Open' : 'Closed' ?></span>
          </div>

          <p class="pay"><?= e(format_salary_range($j['salary_min'], $j['salary_max'], $j['salary_currency'])) ?></p>
          <?php if ($desc !== ''): ?><p class="text"><?= e(mb_strlen($desc) > 180 ? mb_substr($desc, 0, 180) . '…' : $desc) ?></p><?php endif; ?>
          <?php if ($skills): ?>
            <ul class="chips"><?php foreach (array_slice($skills, 0, 8) as $skill): ?><li><?= e($skill) ?></li><?php endforeach; ?></ul>
          <?php endif; ?>

          <div class="row-actions">
            <a class="btn btn-quiet" href="employer_dashboard.php?<?= e(http_build_query(['industry' => $j['industry']])) ?>">Find candidates</a>
            <a class="btn btn-quiet" href="jobs.php?edit=<?= (int) $j['id'] ?>#job-form">Edit</a>
            <form method="POST" action="jobs.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
              <button class="btn btn-quiet" type="submit"><?= $isOpen ? 'Close' : 'Reopen' ?></button>
            </form>
            <form method="POST" action="jobs.php" data-confirm="Delete this job post?" data-detail="<?= e($j['title']) ?> will be removed. This cannot be undone." data-go="Delete" data-keep="Keep it">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
              <button class="btn btn-quiet danger" type="submit">Delete</button>
            </form>
          </div>
          </div>
        </article>
      <?php endforeach; ?>
    </section>

    <?php if ($showForm): ?>
    <aside class="panel form-panel" id="job-form">
      <h2><?= $isEditing ? 'Edit job post' : 'Post a job' ?></h2>
      <form method="POST" action="jobs.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

        <div class="field">
          <label for="title">Job title</label>
          <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" maxlength="150" placeholder="Backend Developer">
          <?= field_error($errors, 'title') ?>
        </div>

        <div class="form-grid">
          <div class="field">
            <label for="industry">Industry</label>
            <input type="text" id="industry" name="industry" value="<?= e($form['industry']) ?>" maxlength="100" list="industry-list" placeholder="Software">
            <datalist id="industry-list"><?php foreach ($industries as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?></datalist>
            <?= field_error($errors, 'industry') ?>
          </div>
          <div class="field">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" value="<?= e($form['location']) ?>" maxlength="255" placeholder="Ahmedabad, India">
            <?= field_error($errors, 'location') ?>
          </div>
        </div>

        <div class="form-grid">
          <div class="field">
            <label for="employment_type">Employment type</label>
            <select id="employment_type" name="employment_type">
              <option value="">Choose…</option>
              <?php foreach ($types as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $form['employment_type'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'employment_type') ?>
          </div>
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
              <option value="open" <?= $form['status'] === 'open' ? 'selected' : '' ?>>Open</option>
              <option value="closed" <?= $form['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
            </select>
          </div>
        </div>

        <div class="form-grid">
          <div class="field">
            <label for="salary_min">Salary min <span class="opt">(optional)</span></label>
            <input type="text" id="salary_min" name="salary_min" value="<?= e($form['salary_min']) ?>" inputmode="decimal" placeholder="500000">
            <?= field_error($errors, 'salary_min') ?>
          </div>
          <div class="field">
            <label for="salary_max">Salary max <span class="opt">(optional)</span></label>
            <input type="text" id="salary_max" name="salary_max" value="<?= e($form['salary_max']) ?>" inputmode="decimal" placeholder="900000">
            <?= field_error($errors, 'salary_max') ?>
          </div>
        </div>

        <div class="field">
          <label for="salary_currency">Currency</label>
          <select id="salary_currency" name="salary_currency">
            <?php foreach ($currencies as $cur): ?>
              <option value="<?= e($cur) ?>" <?= $form['salary_currency'] === $cur ? 'selected' : '' ?>><?= e($cur) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="skills">Skills <span class="opt">(separate with commas)</span></label>
          <input type="text" id="skills" name="skills" value="<?= e($form['skills']) ?>" placeholder="PHP, MySQL, Laravel">
        </div>

        <div class="field">
          <label for="description">Job details</label>
          <textarea id="description" name="description" maxlength="5000" placeholder="What will this person do? What do you offer?"><?= e($form['description']) ?></textarea>
          <?= field_error($errors, 'description') ?>
        </div>

        <div class="form-actions">
          <button class="btn btn-main" type="submit"><?= $isEditing ? 'Save changes' : 'Publish job' ?></button>
          <?php if ($jobs): ?><a class="btn btn-line" href="jobs.php">Cancel</a><?php endif; ?>
        </div>
      </form>
    </aside>
    <?php endif; ?>
  </div>
  <?php endif; ?>
<?php employer_close();
