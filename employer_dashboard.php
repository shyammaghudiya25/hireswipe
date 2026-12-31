<?php
require __DIR__ . '/layout.php';

$uid = require_employer();

$perPage = 50; // Load plenty of candidates for smooth card stack

// ---- Filters from query string ----
$q        = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$location = mb_substr(trim((string) ($_GET['location'] ?? '')), 0, 100);
$industry = mb_substr(trim((string) ($_GET['industry'] ?? '')), 0, 100);
$expOptions = [1 => '1+ years', 2 => '2+ years', 3 => '3+ years', 5 => '5+ years', 10 => '10+ years'];
$minExp = (isset($_GET['min_exp']) && isset($expOptions[(int) $_GET['min_exp']])) ? (int) $_GET['min_exp'] : null;

$hasFilters = ($q !== '' || $location !== '' || $industry !== '' || $minExp !== null);

$setupError  = '';
$picked      = [];
$candidates  = [];
$total       = 0;
$industries  = [];
$counts      = ['accepted' => 0, 'rejected' => 0];

try {
    // ---- Discovery query: Undecided candidates only ----
    $where  = ['NOT EXISTS (SELECT 1 FROM employer_decisions d WHERE d.employer_user_id = :uid AND d.employee_id = e.id)'];
    $params = [':uid' => $uid];

    if ($q !== '') {
        $where[] = '(e.full_name LIKE :q1 OR e.qualification LIKE :q2 OR CAST(e.skills AS CHAR) LIKE :q3 OR CAST(e.industries AS CHAR) LIKE :q4)';
        $like = like_term($q);
        $params += [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
    }
    if ($location !== '') {
        $where[] = 'e.location LIKE :location';
        $params[':location'] = like_term($location);
    }
    if ($industry !== '') {
        $where[] = 'JSON_CONTAINS(e.industries, JSON_QUOTE(:industry))';
        $params[':industry'] = $industry;
    }
    if ($minExp !== null) {
        $where[] = 'e.experience_years >= :min_exp';
        $params[':min_exp'] = $minExp;
    }
    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $whereSql");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT e.id, e.full_name, e.location, e.qualification, e.experience_years, e.expected_salary,
                e.salary_currency, e.industries, e.skills, e.picture_url
         FROM employees e
         WHERE $whereSql
         ORDER BY e.created_at DESC, e.id DESC
         LIMIT :limit"
    );
    foreach ($params as $name => $value) {
        $stmt->bindValue($name, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $candidates = $stmt->fetchAll();

    // ---- Available industries ----
    $seen = [];
    foreach ($pdo->query('SELECT industries FROM employees WHERE industries IS NOT NULL LIMIT 5000') as $row) {
        foreach (json_list($row['industries']) as $name) {
            $seen[mb_strtolower($name)] = $name;
        }
    }
    natcasesort($seen);
    $industries = array_values($seen);

    // ---- Decision Counts ----
    $stmt = $pdo->prepare('SELECT decision, COUNT(*) AS total FROM employer_decisions WHERE employer_user_id = :uid GROUP BY decision');
    $stmt->execute([':uid' => $uid]);
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['decision']] = (int) $row['total'];
    }

    // ---- Recently accepted ----
    $stmt = $pdo->prepare(
        "SELECT e.id, e.full_name, e.picture_url FROM employer_decisions d
         JOIN employees e ON e.id = d.employee_id
         WHERE d.employer_user_id = :uid AND d.decision = 'accepted'
         ORDER BY d.updated_at DESC, d.id DESC LIMIT 6"
    );
    $stmt->execute([':uid' => $uid]);
    $picked = $stmt->fetchAll();
} catch (PDOException $ex) {
    error_log('employer_dashboard.php: ' . $ex->getMessage());
    $setupError = 'The database is missing some tables or columns. Import database/upgrade.sql, then reload this page.';
}

$ctx = employer_context($pdo, $uid);

employer_open('Candidates', $ctx, 'home');
?>
  <?php flash_render(); ?>
  <?php if ($setupError): ?><div class="notice"><?= e($setupError) ?></div><?php endif; ?>

  <div class="hunt">
  <div class="titles"><h1>Candidates</h1><p id="leftCount"><?= $total ?> to review</p></div>
  <form class="filters" method="GET" action="employer_dashboard.php" role="search">
    <div class="icon-in">
      <?= ui_icon('search', 20) ?>
      <input name="q" type="search" value="<?= e($q) ?>" maxlength="100" placeholder="Name, skill or qualification" aria-label="Search by name, skill or qualification">
    </div>
    <button class="btn btn-line filter-toggle" type="button" aria-expanded="false"><?= ui_icon('filter', 20) ?>Filters</button>
    <div class="more">
      <input name="location" type="search" value="<?= e($location) ?>" maxlength="100" placeholder="Any location" aria-label="Location">
      <select name="industry" aria-label="Industry">
        <option value="">Any industry</option>
        <?php foreach ($industries as $name): ?>
          <option value="<?= e($name) ?>" <?= $name === $industry ? 'selected' : '' ?>><?= e($name) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="min_exp" aria-label="Minimum experience">
        <option value="">Any experience</option>
        <?php foreach ($expOptions as $years => $label): ?>
          <option value="<?= $years ?>" <?= $minExp === $years ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-main go" type="submit">Search</button>
  </form>
  </div>
  <?php if ($hasFilters): ?>
    <p class="active-filters">Showing <?= e(implode(', ', array_filter([
        $q !== '' ? '“' . $q . '”' : '', $location, $industry, $minExp !== null ? $expOptions[$minExp] : '',
    ], fn($v) => $v !== ''))) ?>. <a href="employer_dashboard.php">Clear filters</a></p>
  <?php endif; ?>

  <section class="stage" aria-label="Candidate cards">
    <div id="deckRow" <?= $candidates ? '' : 'hidden' ?>>
        <div class="deck" id="deck" data-csrf="<?= e(csrf_token()) ?>" data-total="<?= $total ?>">
          <?php foreach ($candidates as $i => $c) {
              ui_card(
                  candidate_card($c),
                  'wide swipe-card ' . ($i < 3 ? "pos-$i" : 'pos-hidden'),
                  'data-id="' . (int) $c['id'] . '" data-name="' . e($c['full_name']) . '"',
                  true
              );
          } ?>
        </div>
        <div class="choices">
          <button class="choose no" id="btnReject" type="button"><?= ui_icon('no', 28) ?>Reject</button>
          <p class="deck-note">Drag the card, or press <kbd>←</kbd> or <kbd>→</kbd></p>
          <button class="choose yes" id="btnAccept" type="button"><?= ui_icon('yes', 28) ?>Accept</button>
        </div>
    </div>
    <div class="done" id="deckDone" <?= $candidates ? 'hidden' : '' ?>>
      <div class="done-art"><?= ui_art('All reviewed', 3, 3) ?></div>
      <div>
        <?php if ($hasFilters): ?>
          <h2>No more matches</h2>
          <p>Nobody else fits these filters. Clear them to see every candidate you haven't reviewed.</p>
          <a class="btn btn-main" href="employer_dashboard.php">Clear filters</a>
        <?php else: ?>
          <h2>Everyone's reviewed</h2>
          <p>New candidates appear here when they join. In the meantime, book interviews with the people you accepted.</p>
          <a class="btn btn-main" href="interviews.php">Go to interviews</a>
        <?php endif; ?>
      </div>
    </div>
  </section>

    <aside class="panel picked" aria-label="Accepted candidates">
      <div class="picked-head"><h2>Accepted</h2><b id="count-accepted"><?= $counts['accepted'] ?></b><p class="foot"><span id="count-rejected"><?= $counts['rejected'] ?></span> rejected</p></div>
      <p class="sub" id="pickedNone" <?= $picked ? 'hidden' : '' ?>>People you accept appear here, ready to interview.</p>
      <ul id="pickedList">
        <?php foreach ($picked as $p): $pic = safe_image_url($p['picture_url']); ?>
          <li>
            <span class="avatar"><?= ui_art($p['full_name'], 2, 2) ?><?php if ($pic): ?><img src="<?= e($pic) ?>" alt="" onerror="this.remove()"><?php endif; ?></span>
            <div><b><?= e($p['full_name']) ?></b><a href="interviews.php?candidate=<?= (int) $p['id'] ?>">Schedule interview</a></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </aside>
<?php employer_close(['deck.js']);
