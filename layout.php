<?php
// Shared layout for every employer page: navigation, page header, bell and company menu.
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/ui.php';

/** Everything the header needs: company name/logo and the notification bell. */
function employer_context(PDO $pdo, int $uid): array
{
    $ctx = [
        'company'       => 'Your company',
        'logo'          => null,
        'email'         => $_SESSION['email'] ?? '',
        'newCandidates' => 0,
        'newItems'      => [],
        'interviews'    => [],
        'badge'         => 0,
    ];

    try {
        $stmt = $pdo->prepare('SELECT company_name, company_logo_url FROM employers WHERE user_id = :uid ORDER BY id LIMIT 1');
        $stmt->execute([':uid' => $uid]);
        if ($row = $stmt->fetch()) {
            if (!empty($row['company_name'])) {
                $ctx['company'] = $row['company_name'];
            }
            $ctx['logo'] = safe_image_url($row['company_logo_url']);
        }

        // Candidates who joined in the last 7 days and are still undecided.
        $where = 'e.created_at >= (NOW() - INTERVAL 7 DAY)
                  AND NOT EXISTS (SELECT 1 FROM employer_decisions d WHERE d.employer_user_id = :uid AND d.employee_id = e.id)';
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $where");
        $stmt->execute([':uid' => $uid]);
        $ctx['newCandidates'] = (int) $stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT e.full_name, e.location, e.created_at FROM employees e
             WHERE $where ORDER BY e.created_at DESC, e.id DESC LIMIT 4"
        );
        $stmt->execute([':uid' => $uid]);
        $ctx['newItems'] = $stmt->fetchAll();
    } catch (PDOException $ex) {
        error_log('employer_context: ' . $ex->getMessage());
    }

    // Next interviews (table exists after database/upgrade.sql).
    try {
        $stmt = $pdo->prepare(
            "SELECT i.scheduled_at, i.mode, e.full_name
             FROM interviews i JOIN employees e ON e.id = i.employee_id
             WHERE i.employer_user_id = :uid AND i.status = 'scheduled' AND i.scheduled_at >= :now
             ORDER BY i.scheduled_at ASC LIMIT 3"
        );
        $stmt->execute([':uid' => $uid, ':now' => date('Y-m-d H:i:s')]);
        $ctx['interviews'] = $stmt->fetchAll();
    } catch (PDOException $ex) {
    }

    $ctx['badge'] = $ctx['newCandidates'] + count($ctx['interviews']);
    return $ctx;
}

/** Opens the page: top navigation (bottom tabs on phones), bell, company menu and the content area. */
function employer_open(string $title, array $ctx, string $active): void
{
    $nav = [
        'home'       => ['Candidates', 'employer_dashboard.php', 'cards'],
        'jobs'       => ['Job posts',  'jobs.php',               'jobs'],
        'interviews' => ['Interviews', 'interviews.php',         'calendar'],
        'profile'    => ['Company',    'profile.php',            'building'],
    ];
    ui_head($title);
    ?>
<header class="top">
  <?php ui_brand('employer_dashboard.php'); ?>
  <nav class="top-nav" aria-label="Main">
    <?php foreach ($nav as $key => [$label, $href, $icon]): ?>
      <a href="<?= e($href) ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>><?= ui_icon($icon) ?><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="top-end">
    <div class="menu bell">
      <button class="bell-btn" type="button" aria-label="Notifications<?= $ctx['badge'] ? ', ' . (int) $ctx['badge'] . ' new' : '' ?>" aria-expanded="false" data-menu-toggle>
        <?= ui_icon('bell') ?>
        <?php if ($ctx['badge'] > 0): ?><span class="bell-count"><?= $ctx['badge'] > 99 ? '99+' : (int) $ctx['badge'] ?></span><?php endif; ?>
      </button>
      <div class="drop">
        <?php if (!$ctx['newItems'] && !$ctx['interviews']): ?><p class="none">You're up to date. New candidates and interviews show here.</p><?php endif; ?>
        <?php if ($ctx['interviews']): ?>
          <h3>Next interviews</h3>
          <ul><?php foreach ($ctx['interviews'] as $iv): ?><li><?= e($iv['full_name']) ?><span><?= e(format_dt($iv['scheduled_at'])) ?></span></li><?php endforeach; ?></ul>
          <a class="item" href="interviews.php">See all interviews</a>
        <?php endif; ?>
        <?php if ($ctx['newItems']): ?>
          <h3><?= (int) $ctx['newCandidates'] ?> new this week</h3>
          <ul><?php foreach ($ctx['newItems'] as $n): ?><li><?= e($n['full_name']) ?><span><?= e($n['location']) ?>, joined <?= e(time_ago($n['created_at'])) ?></span></li><?php endforeach; ?></ul>
          <a class="item" href="employer_dashboard.php">Review candidates</a>
        <?php endif; ?>
      </div>
    </div>
  <div class="menu company">
    <button class="company-btn" type="button" aria-label="Account menu for <?= e($ctx['company']) ?>" aria-expanded="false" data-menu-toggle>
      <span class="logo"><?= e(initials($ctx['company'])) ?><?php if ($ctx['logo']): ?><img src="<?= e($ctx['logo']) ?>" alt="" onerror="this.remove()"><?php endif; ?></span>
      <span class="pname"><?= e($ctx['company']) ?></span>
      <?= ui_icon('more', 18) ?>
    </button>
    <div class="drop">
      <div class="drop-id"><b><?= e($ctx['company']) ?></b><span><?= e($ctx['email']) ?></span></div>
      <a class="item" href="profile.php">Edit company profile</a>
      <a class="item" href="logout.php">Sign out</a>
    </div>
  </div>
  </div>
</header>
<main class="page">
<?php
}

/** Page title and optional main button. $subHtml and $actionHtml must already be escaped. */
function employer_title(array $ctx, string $title, string $subHtml = '', string $actionHtml = ''): void
{
    ?>
  <div class="page-head">
    <div class="titles">
      <h1><?= e($title) ?></h1>
      <?php if ($subHtml !== ''): ?><p><?= $subHtml ?></p><?php endif; ?>
    </div>
    <?= $actionHtml ?>
  </div>
<?php
}

function employer_close(array $scripts = []): void
{
    echo "</main>\n";
    ui_foot($scripts);
}
