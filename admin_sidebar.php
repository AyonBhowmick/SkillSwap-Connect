<?php
// Shared admin sidebar. Included by every admin page.
$current = basename($_SERVER['PHP_SELF']);
$links = [
    'admin.php'               => ['fa-chart-line',   'Dashboard'],
    'admin_users.php'         => ['fa-users',        'Manage Users'],
    'admin_manage_skills.php' => ['fa-book-open',    'Manage All Skills'],
    'admin_requests.php'      => ['fa-exchange-alt', 'Skill Requests'],
];
?>
<div class="sidebar">
    <h4>SkillSwap Admin</h4>
    <?php foreach ($links as $file => [$icon, $label]): ?>
        <a href="<?php echo $file; ?>" class="<?php echo ($current === $file) ? 'active' : ''; ?>">
            <i class="fas <?php echo $icon; ?>"></i> <?php echo $label; ?>
        </a>
    <?php endforeach; ?>
    <hr style="border-color: #334155;">
    <a href="logout.php" class="text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
