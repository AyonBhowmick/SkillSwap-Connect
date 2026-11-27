<?php
require_once "auth.php";

// -----------------------------
// Who is browsing? (public page, login optional)
// -----------------------------
$isLoggedIn = false;
$userRole   = '';
$userId     = 0;
if (!empty($_SESSION['uid'])) {
    $u = find_one('users', ['_id' => (int)$_SESSION['uid'], 'is_active' => 1], ['projection' => ['role' => 1]]);
    if ($u) {
        $isLoggedIn = true;
        $userRole   = $u['role'];
        $userId     = (int)$u['_id'];
    }
}

$successMsg = "";
$errorMsg = "";

// -----------------------------
// HANDLE ALL POST REQUESTS
// -----------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$isLoggedIn || $userRole !== 'learner') {
        $errorMsg = $isLoggedIn ? "Only Learners can do this." : "Please login first to request a skill.";
    }

    // 1. ADD REQUEST
    elseif (isset($_POST['request_to_learn'])) {
        $skillId = (int)post_str('skill_id');
        $desc    = substr(post_str('description'), 0, 300);
        $skill   = find_one('mentor_skills', ['_id' => $skillId] + visible_skill_filter());

        if (!$skill) {
            $errorMsg = "This skill is not available.";
        } elseif (col('skill_requests')->countDocuments(['learner_id' => $userId, 'mentor_skill_id' => $skillId]) > 0) {
            $errorMsg = "You already have a request for this skill.";
        } else {
            col('skill_requests')->insertOne([
                '_id'              => next_id('skill_requests'),
                'learner_id'       => $userId,
                'mentor_skill_id'  => $skillId,
                'skill_name'       => $skill['skill_name'],
                'description'      => $desc,
                'status'           => 'Pending',
                'progress_percent' => 0,
                'is_completed'     => 0,
                'requested_at'     => now(),
            ]);
            redirect("browser.php?msg=success");   // Redirect to prevent resubmit
        }
    }

    // 2. CANCEL REQUEST (only my own pending one)
    elseif (isset($_POST['cancel_request'])) {
        $skillId = (int)post_str('skill_id');
        $req = find_one('skill_requests', ['learner_id' => $userId, 'mentor_skill_id' => $skillId, 'status' => 'Pending']);
        if ($req) delete_request($req['_id']);
        redirect("browser.php?msg=cancelled");
    }

    // 3. POST CUSTOM DEMAND
    elseif (isset($_POST['post_demand'])) {
        $skillName = substr(post_str('demand_skill'), 0, 100);
        $skillDesc = substr(post_str('demand_desc'), 0, 500);
        if (strlen($skillName) < 2) {
            $errorMsg = "Skill name must be at least 2 characters.";
        } else {
            col('learner_demands')->insertOne([
                '_id'         => next_id('learner_demands'),
                'learner_id'  => $userId,
                'skill_name'  => $skillName,
                'description' => $skillDesc,
                'created_at'  => now(),
            ]);
            redirect("browser.php?msg=demand_posted");
        }
    }
}

// Success message handling from Redirects
$flashMap = [
    'success'       => "Request sent successfully!",
    'cancelled'     => "Request cancelled successfully.",
    'demand_posted' => "Your demand has been posted! Mentors will see this.",
];
$msgKey = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
if (isset($flashMap[$msgKey])) {
    $successMsg = $flashMap[$msgKey];
}

// -----------------------------
// Data Fetching: only approved skills of active mentors
// -----------------------------
$search  = substr(trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : ""), 0, 100);
$visible = visible_skill_filter();
$filter  = $visible;

if ($search !== "") {
    // Case-insensitive "contains" search; user text is escaped so it is never treated as a regex.
    $rx = new MongoDB\BSON\Regex(preg_quote($search), 'i');
    $mentorHits = [];
    foreach (col('users')->find(['role' => 'mentor', '$or' => [['first_name' => $rx], ['last_name' => $rx]]], ['projection' => ['_id' => 1]]) as $u) {
        $mentorHits[] = (int)$u['_id'];
    }
    $filter['$or'] = [
        ['skill_name' => $rx], ['skill_level' => $rx], ['description' => $rx],
        ['mentor_id' => ['$in' => $mentorHits]],
    ];
}
$skills  = find_all('mentor_skills', $filter, ['sort' => ['_id' => -1], 'limit' => 50]);
$mentors = users_by_id(array_column($skills, 'mentor_id'));
foreach ($skills as &$row) {
    $row['first_name'] = $mentors[(int)$row['mentor_id']]['first_name'] ?? '';
    $row['last_name']  = $mentors[(int)$row['mentor_id']]['last_name'] ?? '';
}
unset($row);

$totalSkills = col('mentor_skills')->countDocuments($visible);

// My existing requests, keyed by skill id
$myStatus = [];
if ($isLoggedIn && $userRole === 'learner') {
    foreach (col('skill_requests')->find(['learner_id' => $userId, 'mentor_skill_id' => ['$ne' => null]]) as $r) {
        $myStatus[(int)$r['mentor_skill_id']] = $r['status'];
    }
}
?>
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Browse Skills - SkillSwap</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box;font-family:Arial;}
        body{background:#f5f5f5;color:#333;}
        .header{background:white;padding:15px 20px;border-bottom:1px solid #ddd;display:flex;justify-content:space-between;align-items:center;}
        .logo{font-size:24px;font-weight:bold;color:#4a6cf7;text-decoration:none;}
        .nav{display:flex;gap:15px;align-items:center;}
        .nav a{color:#4a6cf7;text-decoration:none;font-weight:bold;}
        .container{width:90%;max-width:1200px;margin:20px auto;}
        .page-title{background:#4a6cf7;color:white;padding:20px;border-radius:8px;margin-bottom:20px;text-align:center;}
        .search-box{background:white;padding:20px;border-radius:8px;border:1px solid #ddd;margin-bottom:20px;display:flex;gap:10px;}
        .search-box input{flex:1;padding:10px;border:1px solid #ccc;border-radius:4px;font-size:16px;}
        .btn{background:#4a6cf7;color:white;border:none;padding:10px 20px;border-radius:4px;cursor:pointer;font-weight:bold;text-decoration:none;display:inline-block;width:100%;text-align:center;}
        .btn-cancel{background:#dc3545;margin-top:5px; font-size: 12px; padding: 5px;}
        .skills-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px;}
        .skill-card{background:white;border:1px solid #ddd;border-radius:8px;padding:15px;box-shadow:0 2px 5px rgba(0,0,0,0.1);}
        .skill-header{display:flex;justify-content:space-between;align-items:center;}
        .skill-name{font-size:18px;font-weight:bold;}
        .skill-level{background:#e7f4e4;color:#2e7d32;padding:4px 10px;border-radius:12px;font-size:12px;}
        .skill-desc{color:#777;font-size:14px;margin:10px 0;min-height:60px;}
        .msg{padding:12px;border-radius:8px;margin-bottom:15px;}
        .success{background:#d4edda;color:#155724;border:1px solid #c3e6cb;}
        .error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;}
        .req-text{width:100%;padding:10px;margin-bottom:10px;border-radius:4px;border:1px solid #ccc;}
    </style>
</head>
<body>

<div class="header">
    <a href="index.php" class="logo">SkillSwap</a>
    <div class="nav">
        <?php if($isLoggedIn): ?>
            <a href="<?php echo e(dashboard_for($userRole)); ?>">Dashboard</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="signup.php">Sign Up</a>
        <?php endif; ?>
        <a href="index.php">Home</a>
    </div>
</div>

<div class="container">
    <div class="page-title">
        <h1>Browse Available Skills</h1>
        <p>Current Total Skills: <?php echo (int)$totalSkills; ?></p>
    </div>

    <?php if($successMsg): ?><div class="msg success"><?php echo e($successMsg); ?></div><?php endif; ?>
    <?php if($errorMsg): ?><div class="msg error"><?php echo e($errorMsg); ?></div><?php endif; ?>

    <div class="search-box">
        <form method="GET" style="display:contents;">
            <input type="text" name="search" placeholder="Search skills..." value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="btn" style="width:auto;">Search</button>
        </form>
    </div>

    <?php if($isLoggedIn && $userRole === 'learner'): ?>
    <div style="background: white; padding: 20px; border-radius: 8px; border: 2px dashed #4a6cf7; margin-bottom: 25px;">
        <h3 style="color: #4a6cf7; margin-bottom: 10px;">Missing a skill? Request one!</h3>
        <p style="font-size: 14px; color: #666; margin-bottom: 15px;">Post your demand and mentors will see what the market needs!</p>
        <form method="POST" style="display: flex; flex-direction: column; gap: 5px;">
            <?php echo csrf_field(); ?>
            <input type="text" name="demand_skill" placeholder="Skill Name..." class="req-text" maxlength="100" required>
            <textarea name="demand_desc" placeholder="Details..." class="req-text" style="height: 60px;" maxlength="500"></textarea>
            <button type="submit" name="post_demand" class="btn" style="background: #28a745; width: 180px;">Post Demand</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="skills-grid">
        <?php foreach($skills as $row): ?>
            <div class="skill-card">
                <div class="skill-header">
                    <div class="skill-name"><?php echo htmlspecialchars($row['skill_name']); ?></div>
                    <div class="skill-level"><?php echo htmlspecialchars($row['skill_level']); ?></div>
                </div>
                <div style="font-size:13px; color:#666; margin-top:5px;">Mentor: <?php echo htmlspecialchars($row['first_name'].' '.$row['last_name']); ?></div>
                <div class="skill-desc"><?php echo htmlspecialchars($row['description'] ?: 'No description provided.'); ?></div>
                
                <div style="margin-top:15px;">
                    <?php if($isLoggedIn && $userRole === 'learner'):
                        $sid = (int)$row['id'];
                        $res = isset($myStatus[$sid]) ? ['status' => $myStatus[$sid]] : null;
                        
                        if(!$res): ?>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="skill_id" value="<?php echo $sid; ?>">
                                <textarea class="req-text" name="description" placeholder="Short message..." maxlength="300"></textarea>
                                <button type="submit" name="request_to_learn" class="btn">Request to Learn</button>
                            </form>
                        <?php elseif($res['status'] == 'Pending'): ?>
                            <div style="text-align:center;">
                                <span style="color:#f39c12; font-weight:bold; font-size:14px;">Status: Pending</span>
                                <form method="POST">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="skill_id" value="<?php echo $sid; ?>">
                                    <button type="submit" name="cancel_request" class="btn btn-cancel" onclick="return confirm('Cancel?')">Cancel Request</button>
                                </form>
                            </div>
                        <?php elseif($res['status'] == 'Rejected'): ?>
                            <button class="btn" style="background:#999;" disabled>Request Declined</button>
                        <?php else: ?>
                            <button class="btn" style="background:#28a745;" disabled>Already Enrolled</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>