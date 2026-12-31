<?php
require __DIR__ . '/layout.php';

$uid        = require_employer();
$modes      = ['video' => 'Video call', 'phone' => 'Phone call', 'in_person' => 'In person'];
$errors     = [];
$setupError = '';
$accepted   = [];
$openJobs   = [];
$interviews = [];

const SETUP_MESSAGE = 'Interviews need a database update. Import database/upgrade.sql, then reload this page.';

$form = [
    'employee_id'      => (int) ($_GET['candidate'] ?? 0) ?: '',
    'job_post_id'      => '',
    'scheduled_at'     => '',
    'mode'             => 'video',
    'location_or_link' => '',
    'notes'            => '',
];

// Candidates this employer accepted: the only people who can be invited.
function accepted_candidate_ids(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare(
        "SELECT employee_id FROM employer_decisions WHERE employer_user_id = :uid AND decision = 'accepted'"
    );
    $stmt->execute([':uid' => $uid]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// ---------------------------------------------------------------- actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash_set('error', 'Your session expired. Please try again.');
        redirect('interviews.php');
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'schedule') {
            $form = [
                'employee_id'      => (int) ($_POST['employee_id'] ?? 0) ?: '',
                'job_post_id'      => (int) ($_POST['job_post_id'] ?? 0) ?: '',
                'scheduled_at'     => trim($_POST['scheduled_at'] ?? ''),
                'mode'             => $_POST['mode'] ?? 'video',
                'location_or_link' => trim($_POST['location_or_link'] ?? ''),
                'notes'            => trim($_POST['notes'] ?? ''),
            ];

            // Candidate must be one this employer accepted.
            if ($form['employee_id'] === '' || !in_array((int) $form['employee_id'], accepted_candidate_ids($pdo, $uid), true)) {
                $errors['employee_id'] = 'Choose one of your accepted candidates.';
            }

            // Optional job post must belong to this employer.
            if ($form['job_post_id'] !== '') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM job_posts WHERE id = :id AND employer_user_id = :uid');
                $stmt->execute([':id' => $form['job_post_id'], ':uid' => $uid]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors['job_post_id'] = 'Choose one of your job posts.';
                }
            }

            // Date and time must be real and in the future.
            $when = DateTime::createFromFormat('Y-m-d\TH:i', $form['scheduled_at']);
            if (!$when || $when->format('Y-m-d\TH:i') !== $form['scheduled_at']) {
                $errors['scheduled_at'] = 'Pick a date and time.';
            } elseif ($when->getTimestamp() <= time()) {
                $errors['scheduled_at'] = 'Pick a time in the future.';
            }

            if (!isset($modes[$form['mode']])) {
                $form['mode'] = 'video';
                $errors['mode'] = 'Choose how the interview will happen.';
            }

            if (mb_strlen($form['location_or_link']) > 500) {
                $errors['location_or_link'] = 'That is too long (500 characters max).';
            } elseif ($form['mode'] === 'video' && $form['location_or_link'] !== ''
                      && !preg_match('#^https?://\S+$#i', $form['location_or_link'])) {
                $errors['location_or_link'] = 'Enter the full meeting link, starting with https://';
            }
            if (mb_strlen($form['notes']) > 1000) {
                $errors['notes'] = 'Keep notes under 1000 characters.';
            }

            if (!$errors) {
                $stmt = $pdo->prepare(
                    'INSERT INTO interviews (employer_user_id, employee_id, job_post_id, scheduled_at, mode, location_or_link, notes)
                     VALUES (:uid, :eid, :job, :at, :mode, :loc, :notes)'
                );
                $stmt->execute([
                    ':uid'   => $uid,
                    ':eid'   => (int) $form['employee_id'],
                    ':job'   => $form['job_post_id'] === '' ? null : (int) $form['job_post_id'],
                    ':at'    => $when->format('Y-m-d H:i:s'),
                    ':mode'  => $form['mode'],
                    ':loc'   => $form['location_or_link'] === '' ? null : $form['location_or_link'],
                    ':notes' => $form['notes'] === '' ? null : $form['notes'],
                ]);
                flash_set('success', 'Interview scheduled for ' . format_dt($when->format('Y-m-d H:i:s')) . '.');
                redirect('interviews.php');
            }
        } elseif (in_array($action, ['complete', 'cancel'], true)) {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare(
                "UPDATE interviews SET status = :status
                 WHERE id = :id AND employer_user_id = :uid AND status = 'scheduled'"
            );
            $stmt->execute([
                ':status' => $action === 'complete' ? 'completed' : 'cancelled',
                ':id'     => $id,
                ':uid'    => $uid,
            ]);
            flash_set('success', $action === 'complete' ? 'Interview marked as completed.' : 'Interview cancelled.');
            redirect('interviews.php');
        }
    } catch (PDOException $ex) {
        error_log('interviews.php: ' . $ex->getMessage());
        $setupError = SETUP_MESSAGE;
    }
}

// ---------------------------------------------------------------- data for the page
try {
    $stmt = $pdo->prepare(
        "SELECT e.id, e.full_name FROM employees e
         JOIN employer_decisions d ON d.employee_id = e.id AND d.employer_user_id = :uid AND d.decision = 'accepted'
         ORDER BY e.full_name"
    );
    $stmt->execute([':uid' => $uid]);
    $accepted = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT id, title FROM job_posts WHERE employer_user_id = :uid AND status = 'open' ORDER BY title");
    $stmt->execute([':uid' => $uid]);
    $openJobs = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT i.*, e.full_name, e.picture_url, e.location AS candidate_location,
                u.email AS candidate_email, j.title AS job_title
         FROM interviews i
         JOIN employees e ON e.id = i.employee_id
         JOIN users u ON u.id = e.user_id
         LEFT JOIN job_posts j ON j.id = i.job_post_id
         WHERE i.employer_user_id = :uid
         ORDER BY i.scheduled_at DESC LIMIT 200"
    );
    $stmt->execute([':uid' => $uid]);
    $interviews = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('interviews.php: ' . $ex->getMessage());
    $setupError = SETUP_MESSAGE;
}

// Upcoming = scheduled and not yet started. Everything else goes to History.
$now      = time();
$upcoming = [];
$history  = [];
foreach ($interviews as $iv) {
    if ($iv['status'] === 'scheduled' && strtotime($iv['scheduled_at']) >= $now) {
        $upcoming[] = $iv;
    } else {
        $history[] = $iv;
    }
}
$upcoming = array_reverse($upcoming); // soonest first

$ctx = employer_context($pdo, $uid);

/** One interview row, used for both lists. */
function render_interview(array $iv, array $modes, int $now): void
{
    $isDue  = $iv['status'] === 'scheduled' && strtotime($iv['scheduled_at']) < $now;
    $pill   = $isDue ? 'due' : $iv['status'];
    $label  = $isDue ? 'Needs update' : ucfirst($iv['status']);
    $detail = trim((string) $iv['location_or_link']);
    $ts     = strtotime($iv['scheduled_at']);
    ?>
    <article class="row appt">
      <div class="day" aria-hidden="true"><span><?= date('D', $ts) ?></span><b><?= date('j', $ts) ?></b><span><?= date('M', $ts) ?></span></div>
      <div>
        <div class="row-top">
          <div>
            <h3><?= e($iv['full_name']) ?></h3>
            <p class="when"><?= e($modes[$iv['mode']] ?? $iv['mode']) ?>, <time datetime="<?= date('c', $ts) ?>"><?= date('g:i A', $ts) ?><span class="sr-only"> on <?= date('j F Y', $ts) ?></span></time></p>
          </div>
          <span class="state <?= e($pill) ?>"><?= e($label) ?></span>
        </div>
        <div class="meta">
          <?php if ($iv['job_title']): ?><span>For <?= e($iv['job_title']) ?></span><?php endif; ?>
          <a href="mailto:<?= e($iv['candidate_email']) ?>"><?= e($iv['candidate_email']) ?></a>
          <?php if (preg_match('#^https?://#i', $detail)): ?>
            <a href="<?= e($detail) ?>" target="_blank" rel="noopener noreferrer">Join meeting</a>
          <?php elseif ($detail !== ''): ?>
            <span><?= e($detail) ?></span>
          <?php endif; ?>
        </div>
        <?php if (trim((string) $iv['notes']) !== ''): ?><p class="text"><?= nl2br(e($iv['notes'])) ?></p><?php endif; ?>

        <?php if ($iv['status'] === 'scheduled'): ?>
          <div class="row-actions">
            <form method="POST" action="interviews.php">
              <?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?= (int) $iv['id'] ?>">
              <button class="btn btn-quiet" type="submit">Mark completed</button>
            </form>
            <form method="POST" action="interviews.php" data-confirm="Cancel this interview?" data-detail="Your interview with <?= e($iv['full_name']) ?> will move to history." data-go="Cancel interview" data-keep="Keep it">
              <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $iv['id'] ?>">
              <button class="btn btn-quiet danger" type="submit">Cancel interview</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    </article>
    <?php
}

$showForm = $errors || !$interviews || isset($_GET['new']) || isset($_GET['candidate']);

employer_open('Interviews', $ctx, 'interviews');
employer_title(
    $ctx,
    'Interviews',
    count($upcoming) . ' upcoming',
    !$showForm && !$setupError ? '<a class="btn btn-main" href="interviews.php?new=1#schedule-form">Schedule interview</a>' : ''
);
?>
  <?php flash_render(); ?>
  <?php if ($setupError): ?><div class="notice"><?= e($setupError) ?></div><?php endif; ?>

  <?php if (!$setupError || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
  <div class="split <?= $showForm ? 'with-form' : '' ?>">
    <section aria-label="Your interviews">
      <h2 class="group-title">Upcoming</h2>
      <div class="panel rows">
        <?php if (!$upcoming): ?><div class="blank"><h2>Nothing booked</h2><p>Schedule an interview with someone you have accepted and it will show here.</p></div><?php endif; ?>
        <?php foreach ($upcoming as $iv) { render_interview($iv, $modes, $now); } ?>
      </div>

      <?php if ($history): ?>
        <h2 class="group-title">History</h2>
        <div class="panel rows past">
          <?php foreach ($history as $iv) { render_interview($iv, $modes, $now); } ?>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($showForm): ?>
    <aside class="panel form-panel" id="schedule-form">
      <h2>Schedule an interview</h2>
      <?php if (!$accepted): ?>
        <p>You can interview people you have accepted, and you haven't accepted anyone yet.</p><br>
        <a class="btn btn-main" href="employer_dashboard.php">Review candidates</a>
      <?php else: ?>
        <form method="POST" action="interviews.php" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="schedule">

          <div class="field">
            <label for="employee_id">Candidate</label>
            <select id="employee_id" name="employee_id">
              <option value="">Choose a candidate…</option>
              <?php foreach ($accepted as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (string) $form['employee_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'employee_id') ?>
          </div>

          <div class="field">
            <label for="job_post_id">For which job <span class="opt">(optional)</span></label>
            <select id="job_post_id" name="job_post_id">
              <option value="">Not linked to a job post</option>
              <?php foreach ($openJobs as $j): ?>
                <option value="<?= (int) $j['id'] ?>" <?= (string) $form['job_post_id'] === (string) $j['id'] ? 'selected' : '' ?>><?= e($j['title']) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'job_post_id') ?>
          </div>

          <div class="form-grid">
            <div class="field">
              <label for="scheduled_at">Date and time</label>
              <input type="datetime-local" id="scheduled_at" name="scheduled_at" value="<?= e($form['scheduled_at']) ?>" min="<?= e(date('Y-m-d\TH:i')) ?>">
              <div class="hint"><?= APP_TIMEZONE === 'Asia/Kolkata' ? 'India time' : e(APP_TIMEZONE) ?></div>
              <?= field_error($errors, 'scheduled_at') ?>
            </div>
            <div class="field">
              <label for="mode">Interview type</label>
              <select id="mode" name="mode">
                <?php foreach ($modes as $value => $label): ?>
                  <option value="<?= e($value) ?>" <?= $form['mode'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <?= field_error($errors, 'mode') ?>
            </div>
          </div>

          <div class="field">
            <label for="location_or_link">Meeting link, phone or address <span class="opt">(optional)</span></label>
            <input type="text" id="location_or_link" name="location_or_link" value="<?= e($form['location_or_link']) ?>" maxlength="500" placeholder="https://meet.google.com/…">
            <?= field_error($errors, 'location_or_link') ?>
          </div>

          <div class="field">
            <label for="notes">Notes for the candidate <span class="opt">(optional)</span></label>
            <textarea id="notes" name="notes" maxlength="1000" placeholder="Anything they should prepare or know?"><?= e($form['notes']) ?></textarea>
            <?= field_error($errors, 'notes') ?>
          </div>

          <div class="form-actions">
            <button class="btn btn-main" type="submit">Schedule interview</button>
            <?php if ($interviews): ?><a class="btn btn-line" href="interviews.php">Cancel</a><?php endif; ?>
          </div>
        </form>
      <?php endif; ?>
    </aside>
    <?php endif; ?>
  </div>
  <?php endif; ?>
<?php employer_close();
