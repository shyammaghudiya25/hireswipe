<?php
require __DIR__ . '/lib.php';

$wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');

function finish(bool $wantsJson, int $status, array $payload, string $back = ''): void
{
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
    $back = preg_replace('/[^A-Za-z0-9_=&%.+\-]/', '', $back);
    header('Location: employer_dashboard.php' . ($back !== '' ? '?' . $back : ''));
    exit;
}

$back = (string) ($_POST['back'] ?? '');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    finish($wantsJson, 405, ['ok' => false, 'error' => 'Method not allowed.']);
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
    finish(true, 401, ['ok' => false, 'error' => 'Please sign in again.']);
}
$employerUserId = (int) $_SESSION['user_id'];

if (!csrf_valid($_POST['csrf'] ?? null)) {
    finish($wantsJson, 403, ['ok' => false, 'error' => 'Session expired. Refresh the page.'], $back);
}

$employeeId = filter_var($_POST['employee_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$decision   = $_POST['decision'] ?? '';

if ($employeeId === false || !in_array($decision, ['accepted', 'rejected'], true)) {
    finish($wantsJson, 422, ['ok' => false, 'error' => 'Invalid request.'], $back);
}

try {
    $stmt = $pdo->prepare('SELECT full_name FROM employees WHERE id = :id');
    $stmt->execute([':id' => $employeeId]);
    $candidate = $stmt->fetch();
    if (!$candidate) {
        finish($wantsJson, 404, ['ok' => false, 'error' => 'Candidate not found.'], $back);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO employer_decisions (employer_user_id, employee_id, decision)
         VALUES (:uid, :eid, :decision)
         ON DUPLICATE KEY UPDATE decision = :decision_again'
    );
    $stmt->execute([
        ':uid'            => $employerUserId,
        ':eid'            => $employeeId,
        ':decision'       => $decision,
        ':decision_again' => $decision,
    ]);

    $counts = ['accepted' => 0, 'rejected' => 0];
    $stmt = $pdo->prepare(
        'SELECT decision, COUNT(*) AS total FROM employer_decisions WHERE employer_user_id = :uid GROUP BY decision'
    );
    $stmt->execute([':uid' => $employerUserId]);
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['decision']] = (int) $row['total'];
    }

    finish($wantsJson, 200, [
        'ok'       => true,
        'decision' => $decision,
        'name'     => $candidate['full_name'],
        'counts'   => $counts,
    ], $back);
} catch (PDOException $ex) {
    error_log('decision.php: ' . $ex->getMessage());
    finish($wantsJson, 500, ['ok' => false, 'error' => 'The decision was not saved. Try again.'], $back);
}