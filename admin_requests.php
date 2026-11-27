<?php
require_once "auth.php";

// 1. Admin only
$me = require_login('admin');

// 2. Handle Actions (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();
    $id     = (int)post_str('id');
    $action = post_str('action');

    if ($action === 'approve' || $action === 'reject') {
        $status = ($action === 'approve') ? 'Accepted' : 'Rejected';
        col('skill_requests')->updateOne(['_id' => $id, 'status' => 'Pending'], ['$set' => ['status' => $status]]);
        flash('success', "Request " . strtolower($status) . "!");
    } elseif ($action === 'delete') {
        delete_request($id);
        flash('success', "Request deleted!");
    } elseif ($action === 'assign') {
        // value is a mentor_skills id; it must belong to an active mentor
        $skillId = (int)post_str('mentor_id');
        if (find_one('mentor_skills', ['_id' => $skillId, 'mentor_id' => ['$in' => active_mentor_ids()]])) {
            col('skill_requests')->updateOne(['_id' => $id], ['$set' => ['mentor_skill_id' => $skillId]]);
            flash('success', "Mentor assigned successfully!");
        } else {
            flash('success', "Selected mentor course is not available.");
        }
    }
    redirect("admin_requests.php");
}
$msg = take_flash('success');

// 3. Requests with learner + mentor names
$requests  = find_all('skill_requests', [], ['sort' => ['_id' => -1]]);
$skillMap  = skills_by_id(array_column($requests, 'mentor_skill_id'));
$userMap   = users_by_id(array_merge(array_column($requests, 'learner_id'), array_column($skillMap, 'mentor_id')));
foreach ($requests as &$req) {
    $learner = $userMap[(int)$req['learner_id']] ?? null;
    $skill   = $skillMap[(int)$req['mentor_skill_id']] ?? null;
    $mentor  = $skill ? ($userMap[(int)$skill['mentor_id']] ?? null) : null;
    $req['learner_first'] = $learner['first_name'] ?? 'Deleted';
    $req['learner_last']  = $learner['last_name'] ?? 'user';
    $req['mentor_first']  = $mentor['first_name'] ?? null;
    $req['mentor_last']   = $mentor['last_name'] ?? null;
    $req['mentor_skill']  = $skill['skill_name'] ?? null;
}
unset($req);

// 4. Mentor courses available for assignment
$mentors = [];
$mentorUsers = users_by_id(active_mentor_ids());
foreach (find_all('mentor_skills', ['mentor_id' => ['$in' => array_keys($mentorUsers)]]) as $s) {
    $mentors[] = ['id' => $s['_id'], 'skill_name' => $s['skill_name'],
                  'first_name' => $mentorUsers[(int)$s['mentor_id']]['first_name'],
                  'last_name'  => $mentorUsers[(int)$s['mentor_id']]['last_name']];
}

// 5. Statistics
$stats = ['total' => count($requests), 'pending' => 0, 'accepted' => 0, 'rejected' => 0];
foreach ($requests as $r) {
    $k = strtolower($r['status']);
    if (isset($stats[$k])) $stats[$k]++;
}
?>
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Requests | Admin Control</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --sidebar-bg: #1e293b; --main-bg: #f8fafc; --accent: #4f46e5; }
        body { background-color: var(--main-bg); font-family: 'Inter', sans-serif; }
        
        /* Sidebar - Exact match with admin.php */
        .sidebar { width: 260px; height: 100vh; background: var(--sidebar-bg); color: white; position: fixed; padding: 20px; transition: 0.3s; }
        .sidebar h4 { font-weight: 800; letter-spacing: -1px; margin-bottom: 30px; color: #6366f1; }
        .sidebar a { color: #94a3b8; text-decoration: none; padding: 12px 15px; display: block; border-radius: 8px; margin-bottom: 8px; transition: 0.2s; }
        .sidebar a:hover, .sidebar a.active { background: #334155; color: white; }
        .sidebar i { margin-right: 10px; width: 20px; }

        .main-content { margin-left: 260px; padding: 40px; }
        .request-card { background: white; border-radius: 16px; border: none; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .stat-card { border: none; border-radius: 12px; transition: 0.3s; box-shadow: 0 4px 6px rgba(0,0,0,0.02); }
        .badge-status { padding: 6px 12px; border-radius: 20px; font-weight: 600; font-size: 11px; }
        .assign-form-box { background: #f1f5f9; padding: 15px; border-radius: 8px; display: none; margin-top: 10px; }
    </style>
</head>
<body>

<?php include "admin_sidebar.php"; ?>
<div class="main-content">
    <h2 class="fw-bold mb-4">Skill Swap Requests</h2>

    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card p-3 bg-white border-start border-primary border-4">
                <small class="text-muted text-uppercase fw-bold">Total Requests</small>
                <h3 class="fw-bold m-0"><?php echo (int)($stats['total'] ?? 0); ?></h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card p-3 bg-white border-start border-warning border-4">
                <small class="text-muted text-uppercase fw-bold">Pending</small>
                <h3 class="fw-bold m-0"><?php echo (int)($stats['pending'] ?? 0); ?></h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card p-3 bg-white border-start border-success border-4">
                <small class="text-muted text-uppercase fw-bold">Accepted</small>
                <h3 class="fw-bold m-0"><?php echo (int)($stats['accepted'] ?? 0); ?></h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card p-3 bg-white border-start border-danger border-4">
                <small class="text-muted text-uppercase fw-bold">Rejected</small>
                <h3 class="fw-bold m-0"><?php echo (int)($stats['rejected'] ?? 0); ?></h3>
            </div>
        </div>
    </div>

    <?php if($msg): ?>
        <div class="alert alert-success border-0 shadow-sm mb-4">
            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($msg); ?>
        </div>
    <?php endif; ?>

    <div class="card request-card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Learner</th>
                        <th>Skill Required</th>
                        <th>Assigned Mentor</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($requests as $req): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?php echo htmlspecialchars($req['learner_first'] . ' ' . $req['learner_last']); ?></div>
                            <small class="text-muted"><?php echo e(fmt_date($req['requested_at'] ?? null)); ?></small>
                        </td>
                        <td>
                            <div class="fw-bold text-primary"><?php echo htmlspecialchars($req['skill_name']); ?></div>
                            <?php if(!empty($req['description'])): ?>
                                <small class="text-muted d-block" style="max-width: 200px;"><?php echo htmlspecialchars(substr($req['description'], 0, 50)); ?>...</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if(!empty($req['mentor_first'])): ?>
                                <div><i class="fas fa-user-check text-success me-1"></i> <?php echo htmlspecialchars($req['mentor_first'] . ' ' . $req['mentor_last']); ?></div>
                                <small class="text-muted"><?php echo htmlspecialchars($req['mentor_skill']); ?></small>
                            <?php else: ?>
                                <span class="text-muted"><i class="fas fa-user-clock me-1"></i> Unassigned</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php 
                                $statusClass = [
                                    'Pending' => 'bg-warning text-dark',
                                    'Accepted' => 'bg-success text-white',
                                    'Rejected' => 'bg-danger text-white'
                                ][$req['status']] ?? 'bg-secondary';
                            ?>
                            <span class="badge-status badge <?php echo $statusClass; ?>">
                                <?php echo e(strtoupper($req['status'])); ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex gap-2">
                                <?php if($req['status'] == 'Pending'): ?>
                                    <form method="POST" class="d-flex gap-2">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$req['id']; ?>">
                                        <button type="submit" name="action" value="approve" class="btn btn-sm btn-success"><i class="fas fa-check"></i></button>
                                        <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-warning"><i class="fas fa-times"></i></button>
                                    </form>
                                <?php endif; ?>

                                <?php if(empty($req['mentor_skill_id'])): ?>
                                    <button type="button" class="btn btn-sm btn-primary" onclick="toggleAssign(<?php echo (int)$req['id']; ?>)">
                                        <i class="fas fa-user-plus"></i> Assign
                                    </button>
                                <?php endif; ?>

                                <form method="POST" onsubmit="return confirm('Delete this request?')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int)$req['id']; ?>">
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash-alt"></i></button>
                                </form>
                            </div>

                            <div id="assign_box_<?php echo (int)$req['id']; ?>" class="assign-form-box mt-3 shadow-sm border">
                                <form method="POST" class="d-flex gap-2">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="assign">
                                    <input type="hidden" name="id" value="<?php echo (int)$req['id']; ?>">
                                    <select name="mentor_id" class="form-select form-select-sm" required>
                                        <option value="">Select Mentor...</option>
                                        <?php foreach($mentors as $mentor): ?>
                                            <option value="<?php echo (int)$mentor['id']; ?>">
                                                <?php echo e($mentor['skill_name'] . ' - ' . $mentor['first_name'] . ' ' . $mentor['last_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-dark">Done</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function toggleAssign(id) {
        let el = document.getElementById('assign_box_' + id);
        el.style.display = (el.style.display === 'block') ? 'none' : 'block';
    }
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>