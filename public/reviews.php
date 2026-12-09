<?php
require_once dirname(__DIR__) . '/src/bootstrap.php';

$pdo = get_pdo();
$user = require_role(['client', 'freelancer']);
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    verify_csrf();
    $assignmentId = ctype_digit((string) ($_POST['assignment_id'] ?? '')) ? (int) $_POST['assignment_id'] : 0;
    $ratingRaw = trim((string) ($_POST['rating'] ?? ''));
    $comment = trim((string) ($_POST['comment'] ?? ''));

    $errors = [];
    if ($assignmentId <= 0) {
        $errors[] = 'Invalid assignment selected.';
    }
    if (!ctype_digit($ratingRaw) || (int) $ratingRaw < 1 || (int) $ratingRaw > 5) {
        $errors[] = 'Rating must be an integer between 1 and 5.';
    }
    if ($comment === '' || mb_strlen($comment) < 5) {
        $errors[] = 'Review comment must be at least 5 characters.';
    }

    if (empty($errors)) {
        try {
            $asgStmt = $pdo->prepare(
                'SELECT a.id, a.client_id, a.freelancer_id, p.status AS project_status
                 FROM assignments a
                 INNER JOIN projects p ON p.id = a.project_id
                 WHERE a.id = ?
                 LIMIT 1'
            );
            $asgStmt->execute([$assignmentId]);
            $asg = $asgStmt->fetch();

            if (!$asg) {
                throw new RuntimeException('Assignment not found.');
            }
            if ($asg['project_status'] !== 'Completed') {
                throw new RuntimeException('Reviews can only be submitted after the project is Completed.');
            }

            if ((int) $asg['client_id'] === $userId) {
                $revieweeId = (int) $asg['freelancer_id'];
            } elseif ((int) $asg['freelancer_id'] === $userId) {
                $revieweeId = (int) $asg['client_id'];
            } else {
                http_response_code(403);
                throw new RuntimeException('Access denied: only the owning client or assigned freelancer can review this assignment.');
            }

            $ins = $pdo->prepare(
                'INSERT INTO reviews (assignment_id, reviewer_id, reviewee_id, rating, comment)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $ins->execute([$assignmentId, $userId, $revieweeId, (int) $ratingRaw, $comment]);
            set_flash('success', 'Your review has been recorded.');
        } catch (Throwable $e) {
            set_flash('error', $e instanceof PDOException ? friendly_pdo_error($e) : $e->getMessage());
        }
    } else {
        set_flash('error', implode(' ', $errors));
    }
    redirect('/reviews.php');
}

// Completed assignments eligible for review (not yet reviewed by current user)
$pendingStmt = $pdo->prepare(
    "SELECT a.id AS assignment_id, a.project_id, p.title AS project_title,
            CASE WHEN a.client_id = ? THEN fu.full_name ELSE cu.full_name END AS counterpart_name,
            CASE WHEN a.client_id = ? THEN 'Freelancer' ELSE 'Client' END AS counterpart_role
     FROM assignments a
     INNER JOIN projects p ON p.id = a.project_id
     INNER JOIN users cu ON cu.id = a.client_id
     INNER JOIN users fu ON fu.id = a.freelancer_id
     LEFT JOIN reviews r ON r.assignment_id = a.id AND r.reviewer_id = ?
     WHERE p.status = 'Completed'
       AND (a.client_id = ? OR a.freelancer_id = ?)
       AND r.id IS NULL
     ORDER BY a.completed_at DESC"
);
$pendingStmt->execute([$userId, $userId, $userId, $userId, $userId]);
$eligibleAssignments = $pendingStmt->fetchAll();

// Reviews given or received by current user
$revStmt = $pdo->prepare(
    'SELECT r.*, p.title AS project_title,
            ru.full_name AS reviewer_name, ee.full_name AS reviewee_name
     FROM reviews r
     INNER JOIN assignments a ON a.id = r.assignment_id
     INNER JOIN projects p ON p.id = a.project_id
     INNER JOIN users ru ON ru.id = r.reviewer_id
     INNER JOIN users ee ON ee.id = r.reviewee_id
     WHERE r.reviewer_id = ? OR r.reviewee_id = ?
     ORDER BY r.created_at DESC'
);
$revStmt->execute([$userId, $userId]);
$reviews = $revStmt->fetchAll();

$pageTitle = 'Ratings & Reviews';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Ratings &amp; Reviews</h1>
        <p class="page-subtitle">Each participant can submit one rating (1–5) per completed assignment.</p>
    </div>
    <a class="btn btn-secondary" href="<?= e(url(role_dashboard_path($user['role']))) ?>">Back to Dashboard</a>
</div>

<section class="card">
    <h2>Submit a Review for Completed Work</h2>
    <?php if (empty($eligibleAssignments)): ?>
        <div class="empty-state">
            <strong>No completed assignments awaiting your review.</strong>
            Once an assignment is marked Completed, you can rate your counterpart here.
        </div>
    <?php else: ?>
        <?php foreach ($eligibleAssignments as $elig): ?>
            <?php $aid = (int) $elig['assignment_id']; ?>
            <form method="post" action="<?= e(url('/reviews.php')) ?>" class="card" style="background: var(--surface-muted);">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="submit_review">
                <input type="hidden" name="assignment_id" value="<?= $aid ?>">

                <h3 style="margin-bottom: 0.5rem;">
                    <?= e($elig['project_title']) ?>
                    <small class="text-muted">— Reviewing <?= e($elig['counterpart_role']) ?>: <?= e($elig['counterpart_name']) ?></small>
                </h3>

                <div class="form-row">
                    <div class="form-group" style="max-width: 240px;">
                        <label for="rating_<?= $aid ?>">Rating (1 to 5) *</label>
                        <select id="rating_<?= $aid ?>" name="rating" required>
                            <option value="5">5 — Excellent</option>
                            <option value="4">4 — Very Good</option>
                            <option value="3">3 — Satisfactory</option>
                            <option value="2">2 — Needs Improvement</option>
                            <option value="1">1 — Unsatisfactory</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="comment_<?= $aid ?>">Review Comment *</label>
                        <textarea id="comment_<?= $aid ?>" name="comment" required minlength="5" placeholder="Share feedback on technical quality, communication, and timeliness..."></textarea>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Submit Review</button>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Review History (Given &amp; Received)</h2>
    <?php if (empty($reviews)): ?>
        <div class="empty-state">No reviews recorded for your account yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Project</th>
                    <th>Reviewer</th>
                    <th>Reviewee</th>
                    <th>Rating</th>
                    <th>Comment</th>
                    <th>Date</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($reviews as $rev): ?>
                    <tr>
                        <td><strong><?= e($rev['project_title']) ?></strong></td>
                        <td><?= e($rev['reviewer_name']) ?><?= (int) $rev['reviewer_id'] === $userId ? ' (You)' : '' ?></td>
                        <td><?= e($rev['reviewee_name']) ?><?= (int) $rev['reviewee_id'] === $userId ? ' (You)' : '' ?></td>
                        <td><span class="stars"><?= str_repeat('&#9733;', (int) $rev['rating']) ?> (<?= (int) $rev['rating'] ?>/5)</span></td>
                        <td><?= e($rev['comment']) ?></td>
                        <td><?= e(format_datetime($rev['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
