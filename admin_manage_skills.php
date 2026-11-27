<?php
require_once "auth.php";

// 1. Admin only
$me = require_login('admin');

// 2. Actions: approve / reject (hide) / delete  (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();
    $id = (int)post_str('id');
    switch (post_str('action')) {
        case 'approve':
            col('mentor_skills')->updateOne(['_id' => $id], ['$set' => ['is_approved' => 1]]);
            flash('success', "Skill approved - now visible to learners.");
            break;
        case 'reject':
            col('mentor_skills')->updateOne(['_id' => $id], ['$set' => ['is_approved' => 0]]);
            flash('success', "Skill hidden from learners.");
            break;
        case 'delete':
            delete_skill($id);
            flash('success', "Skill deleted successfully!");
            break;
    }
    redirect("admin_manage_skills.php");
}
$successMsg = take_flash('success');
$errorMsg   = "";

// 3. Data Fetching (pending first)
$allSkills = find_all('mentor_skills', [], ['sort' => ['is_approved' => 1, '_id' => -1]]);
$mentors   = users_by_id(array_column($allSkills, 'mentor_id'));
foreach ($allSkills as &$row) {
    $row['first_name'] = $mentors[(int)$row['mentor_id']]['first_name'] ?? 'Deleted';
    $row['last_name']  = $mentors[(int)$row['mentor_id']]['last_name'] ?? 'user';
}
unset($row);
?>
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Skills | Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --sidebar-bg: #1e293b; --main-bg: #f8fafc; }
        body { background-color: var(--main-bg); font-family: 'Inter', sans-serif; display: flex; }
        
        .sidebar { width: 260px; height: 100vh; background: var(--sidebar-bg); color: white; position: fixed; padding: 20px; z-index: 100; }
        .sidebar h4 { color: #6366f1; font-weight: 800; margin-bottom: 30px; }
        .sidebar a { color: #94a3b8; text-decoration: none; padding: 12px 15px; display: block; border-radius: 8px; margin-bottom: 8px; transition: 0.2s; }
        .sidebar a:hover, .sidebar a.active { background: #334155; color: white; }
        
        .main-content { margin-left: 260px; padding: 40px; width: 100%; }
        .skill-card { background: white; border-radius: 16px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    </style>
</head>
<body>

<?php include "admin_sidebar.php"; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Skill Management</h2>
        <span class="badge bg-primary px-3 py-2">
            Total: <?php echo count($allSkills); ?>
        </span>
    </div>

    <?php if($successMsg): ?> <div class="alert alert-success border-0 shadow-sm"><?php echo e($successMsg); ?></div> <?php endif; ?>
    <?php if($errorMsg): ?> <div class="alert alert-danger border-0 shadow-sm"><?php echo e($errorMsg); ?></div> <?php endif; ?>

    <div class="card skill-card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Skill Name</th>
                        <th>Mentor</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(count($allSkills) > 0): ?>
                        <?php foreach($allSkills as $row): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($row['skill_name']); ?></strong><br>
                                <small class="text-muted">Level: <?php echo e($row['skill_level'] ?: 'N/A'); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($row['first_name'] . " " . $row['last_name']); ?></td>
                            <td>
                                <?php if((int)$row['is_approved'] === 1): ?>
                                    <span class="badge bg-success text-white">Verified</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending / Hidden</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <form method="POST" class="btn-group">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                                    <button type="submit" name="action" value="approve" class="btn btn-sm btn-outline-success" title="Approve"><i class="fas fa-check"></i></button>
                                    <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-warning" title="Reject / hide"><i class="fas fa-times"></i></button>
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirm('Delete this skill?')"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" class="text-center">No skills found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>