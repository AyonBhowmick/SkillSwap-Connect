<?php
require_once "auth.php";

/* =========================
   SECURITY: Mentor only
========================= */
$me = require_login('mentor');
$mentorId   = (int)$me['_id'];
$mentorName = $me['first_name'] . " " . $me['last_name'];

/** Ids of all my courses. */
function my_skill_ids($mentorId) {
    $ids = [];
    foreach (col('mentor_skills')->find(['mentor_id' => $mentorId], ['projection' => ['_id' => 1]]) as $s) {
        $ids[] = (int)$s['_id'];
    }
    return $ids;
}

/** The request if it belongs to one of my courses (optionally with a given status), else null. */
function my_request($requestId, $mentorId, $status = null) {
    $filter = ['_id' => (int)$requestId, 'mentor_skill_id' => ['$in' => my_skill_ids($mentorId)]];
    if ($status !== null) $filter['status'] = $status;
    return find_one('skill_requests', $filter);
}

/** Read and validate the course form. Returns [name, level, description] or null. */
function course_input() {
    $name  = substr(post_str('skill_name'), 0, 100);
    $level = post_str('skill_level');
    $desc  = substr(post_str('description'), 0, 500);
    if (strlen($name) < 2 || !in_array($level, ['Beginner', 'Intermediate', 'Advanced'], true)) return null;
    return [$name, $level, $desc];
}

/* =========================================================
   POST ACTIONS (Post/Redirect/Get)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    /* 1) UPDATE PROGRESS - only on my own accepted learners */
    if (isset($_POST['update_progress'])) {
        $requestId = (int)post_str('request_id');
        $prog = max(0, min(100, (int)post_str('progress_percent')));
        if (my_request($requestId, $mentorId, 'Accepted')) {
            col('skill_requests')->updateOne(['_id' => $requestId],
                ['$set' => ['progress_percent' => $prog, 'is_completed' => ($prog >= 100) ? 1 : 0]]);
            flash('success', "Progress updated to $prog%.");
        } else {
            flash('error', "You can only update progress for your own enrolled learners.");
        }
    }

    /* 2) ADD / EDIT / DELETE COURSE */
    if (isset($_POST['add_skill'])) {
        $in = course_input();
        if (!$in) {
            flash('error', "Course title (min 2 characters) and a valid level are required.");
        } else {
            col('mentor_skills')->insertOne([
                '_id'         => next_id('mentor_skills'),
                'mentor_id'   => $mentorId,
                'skill_name'  => $in[0],
                'skill_level' => $in[1],
                'description' => $in[2],
                'is_approved' => 0,
                'created_at'  => now(),
            ]);
            flash('success', "Course submitted. It will be visible to learners after admin approval.");
        }
    }

    if (isset($_POST['edit_skill'])) {
        $skillId = (int)post_str('skill_id');
        $in = course_input();
        if (!$in) {
            flash('error', "Course title (min 2 characters) and a valid level are required.");
        } else {
            col('mentor_skills')->updateOne(['_id' => $skillId, 'mentor_id' => $mentorId],
                ['$set' => ['skill_name' => $in[0], 'skill_level' => $in[1], 'description' => $in[2]]]);
            flash('success', "Course updated successfully.");
        }
    }

    if (isset($_POST['delete_skill'])) {
        if (delete_skill((int)post_str('skill_id'), $mentorId)) flash('success', "Course deleted.");
        else flash('error', "Course not found.");
    }

    /* 3) ENROLLMENT CONTROL (Accept/Reject) */
    if (isset($_POST['request_action'])) {
        $requestId = (int)post_str('request_id');
        $newStatus = (post_str('request_action') === 'accept') ? 'Accepted' : 'Rejected';
        if (my_request($requestId, $mentorId, 'Pending')) {
            col('skill_requests')->updateOne(['_id' => $requestId], ['$set' => ['status' => $newStatus]]);
            flash('success', "Request marked as $newStatus.");
        } else {
            flash('error', "Request not found.");
        }
    }

    /* 4) MESSAGING (REPLY) - receiver is the request's learner, never taken from the form */
    if (isset($_POST['reply_message'])) {
        $requestId = (int)post_str('request_id');
        $msg = substr(post_str('message'), 0, 500);
        $req = my_request($requestId, $mentorId, 'Accepted');
        if ($req && $msg !== "") {
            col('messages')->insertOne([
                '_id'         => next_id('messages'),
                'request_id'  => $requestId,
                'sender_id'   => $mentorId,
                'receiver_id' => (int)$req['learner_id'],
                'message'     => $msg,
                'created_at'  => now(),
            ]);
            flash('success', "Reply sent.");
        } else {
            flash('error', "Message could not be sent.");
        }
    }

    redirect("mentor.php");
}

$successMsg = take_flash('success');
$errorMsg   = take_flash('error');
$notice     = global_notice();

/* =========================================================
   DATA FETCHING
========================================================= */
$mySkills   = find_all('mentor_skills', ['mentor_id' => $mentorId], ['sort' => ['_id' => -1]]);
$mySkillIds = array_map('intval', array_column($mySkills, '_id'));

$requests = find_all('skill_requests', ['mentor_skill_id' => ['$in' => $mySkillIds]], ['sort' => ['_id' => -1]]);
$learners = users_by_id(array_column($requests, 'learner_id'));
foreach ($requests as &$r) {
    $r['first_name'] = $learners[(int)$r['learner_id']]['first_name'] ?? 'Deleted';
    $r['last_name']  = $learners[(int)$r['learner_id']]['last_name'] ?? 'user';
}
unset($r);

$skillCount    = count($mySkills);
$pendingCount  = count(array_filter($requests, fn($r) => $r['status'] === 'Pending'));
$accepted      = array_filter($requests, fn($r) => $r['status'] === 'Accepted');
$totalLearners = count(array_unique(array_column($accepted, 'learner_id')));

// Revenue: accepted learners x hourly rate (0 for free mentors / mentors without a profile).
$profile     = find_one('users', ['_id' => $mentorId], ['projection' => ['mentor_profile' => 1]])['mentor_profile'] ?? [];
$rate        = (($profile['method'] ?? 'free') !== 'free') ? (float)($profile['rate'] ?? 0) : 0;
$totalIncome = number_format(count($accepted) * $rate, 2);

// Market demand: most requested skills
$analysis = [];
foreach (col('learner_demands')->aggregate([
    ['$group' => ['_id' => '$skill_name', 'request_count' => ['$sum' => 1]]],
    ['$sort'  => ['request_count' => -1]],
    ['$limit' => 5],
]) as $row) {
    $analysis[] = ['skill_name' => $row['_id'], 'request_count' => $row['request_count']];
}

$editSkill = null;
if (isset($_GET['edit_skill_id'])) {
    $editSkill = find_one('mentor_skills', ['_id' => (int)$_GET['edit_skill_id'], 'mentor_id' => $mentorId]);
}
?>
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Mentor Dashboard - SkillSwap</title>
    <style>
        /* Existing Styles Preserved */
        *{margin:0;padding:0;box-sizing:border-box;font-family:Arial, sans-serif;}
        body{background:#f5f5f5;color:#333; padding-bottom: 50px;}
        .header{background:white;padding:15px 20px;border-bottom:1px solid #ddd;display:flex;justify-content:space-between;align-items:center;}
        .logo{font-size:24px;font-weight:bold;color:#4a6cf7;text-decoration:none;}
        .nav a{color:#4a6cf7;text-decoration:none;font-weight:bold;margin-left:15px;}
        .container{width:95%;max-width:1200px;margin:20px auto;}
        .page-title{background:#4a6cf7;color:white;padding:20px;border-radius:8px;margin-bottom:20px;text-align:center;}
        .stats{display:flex;gap:15px;margin-bottom:20px;flex-wrap:wrap;}
        .stat-box{flex:1;min-width:200px;background:white;border:1px solid #ddd;border-radius:8px;padding:20px;text-align:center;box-shadow:0 2px 5px rgba(0,0,0,0.05);}
        .stat-num{font-size:28px;font-weight:bold;color:#4a6cf7;}
        .stat-lbl{color:#666;font-size:12px;margin-top:5px;text-transform:uppercase;letter-spacing:1px;}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px;}
        .box{background:white;border:1px solid #ddd;border-radius:8px;padding:20px;box-shadow:0 2px 5px rgba(0,0,0,0.05); margin-bottom: 20px;}
        .box h3{margin-bottom:15px; border-bottom: 1px solid #eee; padding-bottom: 10px;}
        table{width:100%;border-collapse:collapse;margin-top:10px;}
        th, td{border:1px solid #eee;padding:12px;text-align:left;font-size:14px;}
        th{background:#f9f9f9;}
        .btn{padding:8px 14px;border-radius:4px;cursor:pointer;font-weight:bold;text-decoration:none;border:none;display:inline-block;font-size:13px;}
        .btn-blue{background:#4a6cf7;color:white;}
        .btn-green{background:#28a745;color:white;}
        .btn-red{background:#dc3545;color:white;}
        input, select, textarea{width:100%;padding:10px;border:1px solid #ccc;border-radius:4px;margin-top:8px;}
        .msg{padding:15px;border-radius:8px;margin-bottom:15px; font-weight: bold;}
        .success{background:#d4edda;color:#155724;border:1px solid #c3e6cb;}
        .error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;}
        .notice{background:#e8edff;color:#2a3d8f;border:1px solid #c5d0ff;font-weight:normal;}
        .badge{padding:3px 8px;border-radius:10px;font-size:11px;font-weight:bold;}
        .badge-live{background:#d4edda;color:#155724;}
        .badge-wait{background:#fff3cd;color:#856404;}
        .msg-box{background:#f9f9f9; padding:10px; border-radius:5px; margin-top:10px; font-size:13px;}
        .chat-area{max-height:150px; overflow-y:auto; background:white; padding:10px; border-radius:4px; border:1px solid #eee; margin-bottom:10px;}
        @media (max-width: 900px){.grid{grid-template-columns:1fr;}}
    </style>
</head>
<body>

<div class="header">
    <a href="index.php" class="logo">SkillSwap</a>
    <div class="nav">
        <a href="browser.php">Browse</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="container">
    <div class="page-title">
        <h1>Mentor Console</h1>
        <p>Welcome, <?php echo e($mentorName); ?>. Control your courses and learners.</p>
    </div>

    <?php if($notice): ?><div class="msg notice">📢 <?php echo nl2br(e($notice)); ?></div><?php endif; ?>
    <?php if($successMsg): ?><div class="msg success"><?php echo e($successMsg); ?></div><?php endif; ?>
    <?php if($errorMsg): ?><div class="msg error"><?php echo e($errorMsg); ?></div><?php endif; ?>

    <div class="stats">
        <div class="stat-box"><div class="stat-num"><?php echo $skillCount; ?></div><div class="stat-lbl">My Courses</div></div>
        <div class="stat-box"><div class="stat-num"><?php echo $pendingCount; ?></div><div class="stat-lbl">Waitlist</div></div>
        <div class="stat-box" style="border-top: 4px solid #28a745;"><div class="stat-num"><?php echo $totalLearners; ?></div><div class="stat-lbl">Active Learners</div></div>
        <div class="stat-box" style="border-top: 4px solid #ffc107;"><div class="stat-num">$<?php echo $totalIncome; ?></div><div class="stat-lbl">Net Revenue</div></div>
    </div>

    <div class="grid">
        <div class="box">
            <h3><?php echo $editSkill ? "Update Course" : "Create New Course"; ?></h3>
            <form method="POST" action="mentor.php">
                <?php echo csrf_field(); ?>
                <?php if($editSkill): ?><input type="hidden" name="skill_id" value="<?php echo (int)$editSkill['id']; ?>"><?php endif; ?>
                <label>Course Title</label>
                <input type="text" name="skill_name" maxlength="100" value="<?php echo $editSkill ? e($editSkill['skill_name']) : ''; ?>" required>
                
                <label style="display:block; margin-top:10px;">Difficulty Level</label>
                <select name="skill_level">
                    <option <?php if($editSkill && $editSkill['skill_level']=='Beginner') echo 'selected'; ?>>Beginner</option>
                    <option <?php if($editSkill && $editSkill['skill_level']=='Intermediate') echo 'selected'; ?>>Intermediate</option>
                    <option <?php if($editSkill && $editSkill['skill_level']=='Advanced') echo 'selected'; ?>>Advanced</option>
                </select>

                <label style="display:block; margin-top:10px;">Syllabus / Description</label>
                <textarea name="description" rows="3" maxlength="500"><?php echo $editSkill ? e($editSkill['description']) : ''; ?></textarea>
                
                <button type="submit" name="<?php echo $editSkill ? 'edit_skill' : 'add_skill'; ?>" class="btn btn-blue" style="width:100%; margin-top:15px;">
                    <?php echo $editSkill ? "Save Changes" : "Launch Course"; ?>
                </button>
            </form>
        </div>

        <div class="box">
            <h3>📊 Market Demand Analysis</h3>
            <p style="font-size:12px; color:#666; margin-bottom:10px;">Highest requested skills from learners:</p>
            <table>
                <tr><th>Skill Name</th><th>Total Requests</th></tr>
                <?php foreach($analysis as $row): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($row['skill_name']); ?></strong></td>
                    <td><span style="background: #4a6cf7; color:white; padding: 2px 8px; border-radius: 10px; font-size: 11px;"><?php echo (int)$row['request_count']; ?> Learners</span></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="box">
        <h3>Learner Management & Chat</h3>
        <?php if(count($requests) > 0): ?>
        <table>
            <tr><th>Learner Name</th><th>Course</th><th>Status</th><th>Control & Conversations</th></tr>
            <?php foreach($requests as $r): ?>
            <tr>
                <td><?php echo htmlspecialchars($r['first_name']." ".$r['last_name']); ?></td>
                <td><?php echo htmlspecialchars($r['skill_name']); ?></td>
                <td><strong><?php echo e($r['status']); ?></strong></td>
                <td style="width: 50%;">
                    <?php if($r['status'] == 'Pending'): ?>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="request_id" value="<?php echo (int)$r['id']; ?>">
                            <button type="submit" name="request_action" value="accept" class="btn btn-green">Enroll Learner</button>
                            <button type="submit" name="request_action" value="reject" class="btn btn-red">Decline</button>
                        </form>
                    <?php elseif($r['status'] == 'Rejected'): ?>
                        <span style="color:#999;">Declined</span>
                    <?php else: ?>
                        <div style="background:#eef2ff; padding:8px; border-radius:5px; margin-bottom:10px;">
                            <form method="POST" style="display:flex; align-items:center; gap:10px;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="request_id" value="<?php echo (int)$r['id']; ?>">
                                <span style="font-size:11px;">Progress %:</span>
                                <input type="number" name="progress_percent" value="<?php echo (int)$r['progress_percent']; ?>" min="0" max="100" style="width:50px; margin:0; padding:2px;">
                                <button type="submit" name="update_progress" class="btn btn-blue" style="padding:2px 8px; font-size:11px;">Update</button>
                            </form>
                        </div>

                        <div class="msg-box">
                            <div class="chat-area">
                                <?php
                                $rid = (int)$r['id'];
                                $msgs = find_all('messages', ['request_id' => $rid], ['sort' => ['_id' => 1]]);
                                foreach($msgs as $m){
                                    $m['first_name'] = $r['first_name'];
                                    $isMe = ((int)$m['sender_id'] === $mentorId);
                                    $style = $isMe ? "text-align:right; color:#4a6cf7;" : "text-align:left; color:#333;";
                                    echo "<div style='$style font-size:12px; margin-bottom:5px;'><strong>".($isMe ? "Me" : e($m['first_name'])).":</strong> ".e($m['message'])."</div>";
                                }
                                ?>
                            </div>
                            <form method="POST" style="display:flex; gap:5px;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="request_id" value="<?php echo (int)$r['id']; ?>">
                                <input type="text" name="message" placeholder="Type..." maxlength="500" required style="flex:1; margin:0; padding:5px; font-size:12px;">
                                <button type="submit" name="reply_message" class="btn btn-blue" style="padding:5px 10px;">Reply</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php else: ?>
        <p>No active learners or requests.</p>
        <?php endif; ?>
    </div>

    <div class="box">
        <h3>My Courses</h3>
        <table>
            <tr><th>Course Name</th><th>Level</th><th>Status</th><th>Action</th></tr>
                        <?php foreach($mySkills as $s): ?>
            <tr>
                <td><?php echo htmlspecialchars($s['skill_name']); ?></td>
                <td><?php echo e($s['skill_level']); ?></td>
                <td><?php if((int)$s['is_approved'] === 1): ?><span class="badge badge-live">Live</span><?php else: ?><span class="badge badge-wait">Awaiting admin approval</span><?php endif; ?></td>
                <td>
                    <a href="mentor.php?edit_skill_id=<?php echo (int)$s['id']; ?>" class="btn btn-blue">Edit</a>
                    <form method="POST" style="display:inline;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="skill_id" value="<?php echo (int)$s['id']; ?>">
                        <button type="submit" name="delete_skill" class="btn btn-red" onclick="return confirm('Delete course?');">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
</body>
</html>