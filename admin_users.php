<?php
require_once "auth.php";

// 1. Admin only
$me = require_login('admin');

// 2. Handle Actions (POST + CSRF). Admin accounts can never be changed from here.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();
    $id     = (int)post_str('id');
    $action = post_str('action');
    $updates = [
        'approve'      => [['role' => ['$ne' => 'admin']], ['is_active' => 1],      "User activated!"],
        'deactivate'   => [['role' => ['$ne' => 'admin']], ['is_active' => 0],      "User deactivated!"],
        'make_mentor'  => [['role' => 'learner'],          ['role' => 'mentor'],   "User promoted to Mentor!"],
        'make_learner' => [['role' => 'mentor'],           ['role' => 'learner'],  "User role changed to Learner!"],
    ];
    if (isset($updates[$action])) {
        [$where, $set, $text] = $updates[$action];
        $res = col('users')->updateOne(['_id' => $id] + $where, ['$set' => $set]);
        flash('success', $res->getModifiedCount() > 0 ? $text : "No change made.");
    } elseif ($action === 'delete') {
        flash('success', delete_user($id) ? "User deleted successfully!" : "No change made.");
    }
    redirect("admin_users.php");
}
$msg = take_flash('success');

// 3. Fetch All Users
$users = find_all('users', ['role' => ['$ne' => 'admin']],
                  ['sort' => ['_id' => -1], 'projection' => ['role' => 1, 'first_name' => 1, 'last_name' => 1, 'email' => 1, 'is_active' => 1]]);
?>
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | Admin Control</title>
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
        .user-card { background: white; border-radius: 16px; border: none; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .status-badge { padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .btn-action { padding: 5px 10px; font-size: 13px; border-radius: 6px; text-decoration: none; margin-right: 5px; }
    </style>
</head>
<body>

<?php include "admin_sidebar.php"; ?>
<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">User Management</h2>
            <p class="text-muted">Monitor, Verify, and Control all platform members.</p>
        </div>
        <div class="search-box">
            <input type="text" id="userInput" class="form-control" placeholder="Search by name or email...">
        </div>
    </div>

    <?php if($msg): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4">
            <i class="fas fa-check-circle me-2"></i> <?php echo e($msg); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card user-card p-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="usersTable">
                <thead class="table-light">
                    <tr>
                        <th>User Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($users as $user): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></div>
                            <small class="text-muted">ID: #<?php echo (int)$user['id']; ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td>
                            <span class="badge bg-light text-dark border">
                                <?php echo e(strtoupper($user['role'])); ?>
                            </span>
                        </td>
                        <td>
                            <?php if((int)$user['is_active'] === 1): ?>
                                <span class="status-badge bg-success text-white">Active</span>
                            <?php else: ?>
                                <span class="status-badge bg-warning text-dark">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php
                                $uidRow = (int)$user['id'];
                                $actions = [];
                                $actions[] = ((int)$user['is_active'] === 1)
                                    ? ['deactivate', 'btn-outline-warning', 'Deactivate', '']
                                    : ['approve', 'btn-outline-success', 'Activate', ''];
                                $actions[] = ($user['role'] === 'learner')
                                    ? ['make_mentor', 'btn-outline-primary', 'Make Mentor', '']
                                    : ['make_learner', 'btn-outline-secondary', 'Make Learner', ''];
                                $actions[] = ['delete', 'btn-outline-danger', '<i class="fas fa-trash"></i>', "Permanently delete this user?"];
                            ?>
                            <?php foreach ($actions as [$act, $cls, $label, $confirm]): ?>
                                <form method="POST" class="d-inline" <?php if ($confirm) echo 'onsubmit="return confirm(\'' . $confirm . '\')"'; ?>>
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo $uidRow; ?>">
                                    <button type="submit" name="action" value="<?php echo $act; ?>" class="btn-action btn <?php echo $cls; ?>"><?php echo $label; ?></button>
                                </form>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // Real-time Search Logic
    document.getElementById('userInput').addEventListener('input', function() {
        let filter = this.value.toLowerCase();
        let rows = document.querySelectorAll('#usersTable tbody tr');
        
        rows.forEach(row => {
            let text = row.textContent.toLowerCase();
            row.style.display = text.includes(filter) ? '' : 'none';
        });
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>