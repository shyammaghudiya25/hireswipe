<?php
require __DIR__ . '/lib.php';
require __DIR__ . '/ui.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employee') {
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ?');
$stmt->execute([$_SESSION['user_id']]);
$employee = $stmt->fetch();

// Interviews employers have booked with this person (table exists after database/upgrade.sql).
$interviews = [];
if ($employee) {
    try {
        $stmt = $pdo->prepare(
            "SELECT i.scheduled_at, i.mode, i.location_or_link, i.notes, j.title AS job_title,
                    (SELECT company_name FROM employers em WHERE em.user_id = i.employer_user_id ORDER BY em.id LIMIT 1) AS company
             FROM interviews i LEFT JOIN job_posts j ON j.id = i.job_post_id
             WHERE i.employee_id = :eid AND i.status = 'scheduled' AND i.scheduled_at >= :now
             ORDER BY i.scheduled_at LIMIT 20"
        );
        $stmt->execute([':eid' => $employee['id'], ':now' => date('Y-m-d H:i:s')]);
        $interviews = $stmt->fetchAll();
    } catch (PDOException $ex) {
        error_log('employee_dashboard.php: ' . $ex->getMessage());
    }
}
$modes = ['video' => 'Video call', 'phone' => 'Phone call', 'in_person' => 'In person'];

ui_head('My card', 'bare');
?>
<header class="seeker-bar">
  <?php ui_brand('employee_dashboard.php'); ?>
  <a class="btn btn-line" href="logout.php">Sign out</a>
</header>
<main class="seeker">
  <?php $b = $employee ? candidate_card($employee) : null; ?>
  <h1>Hello<?= $employee ? ', ' . e(explode(' ', trim($employee['full_name']))[0]) : '' ?></h1>
  <p class="lead"><?= $employee ? 'This is the card employers see. The artwork is made from your name.' : 'Your account has no candidate profile yet, so employers cannot see you.' ?></p>
  <?php if ($b) { ui_card($b, 'wide'); } ?>
  <div class="seeker-cols">
  <section>
    <h2 class="group-title">Your interviews</h2>
    <div class="panel rows">
      <?php if (!$interviews): ?><div class="blank"><h2>No interviews yet</h2><p>When an employer books one with you, the time and joining details show here.</p></div><?php endif; ?>
      <?php foreach ($interviews as $iv): $ts = strtotime($iv['scheduled_at']); $where = trim((string) $iv['location_or_link']); ?>
        <article class="row appt">
          <div class="day" aria-hidden="true"><span><?= date('D', $ts) ?></span><b><?= date('j', $ts) ?></b><span><?= date('M', $ts) ?></span></div>
          <div>
            <h3><?= e($iv['company'] ?: 'An employer') ?></h3>
            <p class="when"><?= e($modes[$iv['mode']] ?? $iv['mode']) ?>, <time datetime="<?= date('c', $ts) ?>"><?= date('g:i A', $ts) ?><span class="sr-only"> on <?= date('j F Y', $ts) ?></span></time></p>
            <div class="meta">
              <?php if ($iv['job_title']): ?><span>For <?= e($iv['job_title']) ?></span><?php endif; ?>
              <?php if (preg_match('#^https?://#i', $where)): ?><a href="<?= e($where) ?>" target="_blank" rel="noopener noreferrer">Join meeting</a>
              <?php elseif ($where !== ''): ?><span><?= e($where) ?></span><?php endif; ?>
            </div>
            <?php if (trim((string) $iv['notes']) !== ''): ?><p class="text"><?= nl2br(e($iv['notes'])) ?></p><?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    </section>
    <?php if ($employee): ?>
    <section>
    <h2 class="group-title">Your details</h2>
    <dl class="panel rows details">
      <div><dt>Qualification</dt><dd><?= e($employee['qualification'] ?: 'Not added') ?></dd></div>
      <div><dt>Experience</dt><dd><?= e($b['exp']) ?></dd></div>
      <div><dt>Expected salary</dt><dd><?= e($b['pay']) ?></dd></div>
      <div><dt>Location</dt><dd><?= e($employee['location']) ?></dd></div>
      <div><dt>Skills</dt><dd><?= e($b['skills'] ? implode(', ', $b['skills']) : 'Not added') ?></dd></div>
    </dl>
    </section>
    <?php endif; ?>
  </div>
</main>
<?php ui_foot();
