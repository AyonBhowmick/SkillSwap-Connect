<?php
require_once "auth.php";

/* =========================
   SECURITY: Learner only
========================= */
$me = require_login('learner');
$learnerId   = (int)$me['_id'];
$learnerName = $me['first_name'] . " " . $me['last_name'];

/* =========================================================
   POST ACTIONS (Post/Redirect/Get: refresh never re-sends)
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    /* 1) REQUEST A NEW SKILL */
    if (isset($_POST['request_skill'])) {
        $mentorSkillId = (int)post_str('mentor_skill_id');
        $note = substr(post_str('learner_note'), 0, 500);

        // Course must be approved and belong to an active mentor. Name comes from the DB, not the form.
        $skill = find_one('mentor_skills', ['_id' => $mentorSkillId] + visible_skill_filter());

        if (!$skill) {
            flash('error', "This course is not available.");
        } elseif (col('skill_requests')->countDocuments(['learner_id' => $learnerId, 'mentor_skill_id' => $mentorSkillId]) > 0) {
            flash('error', "You have already applied for this course.");
        } else {
            col('skill_requests')->insertOne([
                '_id'              => next_id('skill_requests'),
                'learner_id'       => $learnerId,
                'mentor_skill_id'  => $mentorSkillId,
                'skill_name'       => $skill['skill_name'],
                'description'      => $note,
                'status'           => 'Pending',
                'progress_percent' => 0,
                'is_completed'     => 0,
                'requested_at'     => now(),
            ]);
            flash('success', "Application sent to mentor!");
        }
    }

    /* 2) MESSAGING */
    if (isset($_POST['send_msg'])) {
        $requestId = (int)post_str('request_id');
        $msg = substr(post_str('message'), 0, 500);

        // Only on my own accepted request; receiver is that course's mentor (never trusted from the form).
        $req   = find_one('skill_requests', ['_id' => $requestId, 'learner_id' => $learnerId, 'status' => 'Accepted']);
        $skill = ($req && $req['mentor_skill_id'] !== null) ? find_one('mentor_skills', ['_id' => (int)$req['mentor_skill_id']]) : null;

        if (!$skill || $msg === "") {
            flash('error', "Message could not be sent.");
        } else {
            col('messages')->insertOne([
                '_id'         => next_id('messages'),
                'request_id'  => $requestId,
                'sender_id'   => $learnerId,
                'receiver_id' => (int)$skill['mentor_id'],
                'message'     => $msg,
                'created_at'  => now(),
            ]);
            flash('success', "Message sent to mentor.");
        }
    }

    redirect("learner.php");
}

$successMsg = take_flash('success');
$errorMsg   = take_flash('error');
$notice     = global_notice();

/* =========================================================
   DATA FETCHING
========================================================= */
// Requests stay visible even if the mentor later deleted the course (mentor_skill_id = null).
$myRequests = find_all('skill_requests', ['learner_id' => $learnerId], ['sort' => ['_id' => -1]]);
$skillMap   = skills_by_id(array_column($myRequests, 'mentor_skill_id'));
$mentorMap  = users_by_id(array_column($skillMap, 'mentor_id'));
foreach ($myRequests as &$r) {
    $skill = $skillMap[(int)$r['mentor_skill_id']] ?? null;
    $mentor = $skill ? ($mentorMap[(int)$skill['mentor_id']] ?? null) : null;
    $r['mentor_id'] = $skill ? (int)$skill['mentor_id'] : null;
    $r['m_first']   = $mentor['first_name'] ?? null;
    $r['m_last']    = $mentor['last_name'] ?? null;
}
unset($r);

$activeCount = $pendingCount = $masteredCount = 0;
foreach ($myRequests as $r) {
    if ($r['status'] === 'Pending') $pendingCount++;
    if ($r['status'] === 'Accepted') {
        if ((int)$r['progress_percent'] >= 100) $masteredCount++; else $activeCount++;
    }
}

// Suggestions: visible courses the learner has not applied to yet, 3 at random.
$appliedIds = array_values(array_filter(array_map('intval', array_column($myRequests, 'mentor_skill_id'))));
$suggested  = [];
foreach (col('mentor_skills')->aggregate([
    ['$match'  => visible_skill_filter() + ['_id' => ['$nin' => $appliedIds]]],
    ['$sample' => ['size' => 3]],
]) as $s) {
    $suggested[] = with_id($s);
}
$suggestMentors = users_by_id(array_column($suggested, 'mentor_id'));
foreach ($suggested as &$s) {
    $s['first_name'] = $suggestMentors[(int)$s['mentor_id']]['first_name'] ?? '';
    $s['last_name']  = $suggestMentors[(int)$s['mentor_id']]['last_name'] ?? '';
}
unset($s);

$statusClass = ['Accepted' => 'status-accepted', 'Pending' => 'status-pending', 'Rejected' => 'status-rejected'];
?>
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Learner Dashboard - SkillSwap</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box;font-family:'Segoe UI', sans-serif;}
        body{background:#f0f2f5; color:#333;}
        .navbar{background:#4a6cf7; padding:15px 50px; display:flex; justify-content:space-between; color:white;}
        .navbar a{color:white; text-decoration:none; font-weight:600; margin-left:20px;}
        .container{max-width:1200px; margin:30px auto; padding:0 20px;}
        .alert{padding:15px; border-radius:8px; margin-bottom:20px; font-weight: 500;}
        .alert-success{background:#d4edda; color:#155724; border:1px solid #c3e6cb;}
        .alert-error{background:#f8d7da; color:#721c24; border:1px solid #f5c6cb;}
        .alert-notice{background:#e8edff; color:#2a3d8f; border:1px solid #c5d0ff;}
        .header-stats{display:flex; gap:20px; margin-bottom:30px;}
        .stat-card{flex:1; background:white; padding:20px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,0.05); text-align:center;}
        .stat-card h2{color:#4a6cf7; font-size:32px;}
        .grid{display:grid; grid-template-columns: 2fr 1fr; gap:30px;}
        .box{background:white; padding:25px; border-radius:12px; box-shadow:0 4px 6px rgba(0,0,0,0.05); margin-bottom:20px;}
        /* Progress Bar Styling */
        .progress-container{background:#eee; border-radius:10px; height:12px; margin:10px 0; overflow:hidden; position: relative;}
        .progress-fill{background: linear-gradient(90deg, #4a6cf7, #6e8efb); height:100%; border-radius:10px; transition: width 0.8s ease-in-out;}
        .course-item{border-bottom:1px solid #eee; padding:15px 0; display:flex; justify-content:space-between; align-items:center;}
        .status-badge{padding:5px 12px; border-radius:20px; font-size:12px; font-weight:bold;}
        .status-accepted{background:#d4edda; color:#155724;}
        .status-pending{background:#fff3cd; color:#856404;}
        .status-rejected{background:#f8d7da; color:#721c24;}
        .btn{padding:10px 20px; border-radius:8px; border:none; cursor:pointer; font-weight:600; transition:0.3s;}
        .btn-primary{background:#4a6cf7; color:white;}
        .btn-outline{border:1px solid #4a6cf7; color:#4a6cf7; background:none;}
        .mentor-card{border:1px solid #eee; padding:15px; border-radius:8px; margin-top:10px;}
        input, textarea{width:100%; padding:10px; margin:10px 0; border:1px solid #ddd; border-radius:6px;}
        .certificate-link{color:#4a6cf7; font-size:13px; text-decoration:none; display:block; margin-top:5px; font-weight: bold;}
    </style>
</head>
<body>

<div class="navbar">
    <div style="font-size:24px; font-weight:bold;">SkillSwap</div>
    <div>
        <a href="browser.php">Explore Mentors</a>
        <a href="learner.php">My Learning</a>
        <a href="logout.php">Logout</a>
    </div>
</div>

<div class="container">
    <?php if($notice): ?><div class="alert alert-notice">📢 <?php echo nl2br(e($notice)); ?></div><?php endif; ?>
    <?php if($successMsg): ?><div class="alert alert-success"><?php echo e($successMsg); ?></div><?php endif; ?>
    <?php if($errorMsg): ?><div class="alert alert-error"><?php echo e($errorMsg); ?></div><?php endif; ?>

    <div style="margin-bottom:20px;">
        <h1>Hello, <?php echo e($learnerName); ?> 👋</h1>
    </div>

    <div class="header-stats">
        <div class="stat-card"><h2><?php echo $activeCount; ?></h2><p>Courses in Progress</p></div>
        <div class="stat-card"><h2><?php echo $pendingCount; ?></h2><p>Pending Applications</p></div>
        <div class="stat-card"><h2><?php echo $masteredCount; ?></h2><p>Skills Mastered</p></div>
    </div>

    <div class="grid">
        <div class="box">
            <h3>My Learning Path</h3>
            <?php if(count($myRequests) > 0): ?>
                <?php foreach($myRequests as $r): $rid = (int)$r['id']; ?>
                <div class="course-item">
                    <div style="flex:1;">
                        <h4 style="margin-bottom:5px;"><?php echo e($r['skill_name']); ?></h4>
                        <small>Mentor: <strong><?php echo e($r['m_first'] !== null ? $r['m_first'] . " " . $r['m_last'] : 'Course removed'); ?></strong></small>

                        <?php if($r['status'] === 'Accepted'): ?>
                            <?php $prog = (int)$r['progress_percent']; ?>
                            <div class="progress-container">
                                <div class="progress-fill" style="width: <?php echo $prog; ?>%;"></div>
                            </div>
                            <small>Progress: <strong><?php echo $prog; ?>%</strong> completed</small>

                            <?php if($prog >= 100): ?>
                                <a href="certificate.php?id=<?php echo $rid; ?>" class="certificate-link">🎓 Download Certificate</a>
                            <?php else: ?>
                                <span class="certificate-link" style="color:#999;">🔒 Certificate unlocks at 100%</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div style="text-align:right;">
                        <span class="status-badge <?php echo $statusClass[$r['status']] ?? 'status-pending'; ?>">
                            <?php echo e($r['status']); ?>
                        </span>

                        <?php if($r['status'] === 'Accepted' && $r['mentor_id'] !== null): ?>
                            <button onclick="toggleChat(<?php echo $rid; ?>)" class="btn btn-outline" style="margin-top:10px; display:block;">Chat with Mentor</button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if($r['status'] === 'Accepted' && $r['mentor_id'] !== null): ?>
                <div id="chat-<?php echo $rid; ?>" class="box" style="display:none; margin-top:10px; background:#f9f9f9;">
                    <h5>Conversation with <?php echo e($r['m_first'] ?? 'Mentor'); ?></h5>
                    <div style="height:150px; overflow-y:auto; border:1px solid #ddd; background:white; padding:10px; margin:10px 0;" id="msg-area-<?php echo $rid; ?>">
                        <?php
                            $msgs = find_all('messages', ['request_id' => $rid], ['sort' => ['_id' => 1]]);
                            foreach($msgs as $m){
                                $mine  = ((int)$m['sender_id'] === $learnerId);
                                $align = $mine ? 'text-align:right;' : '';
                                $color = $mine ? '#e3f2fd' : '#f5f5f5';
                                echo "<div style='$align margin-bottom:5px;'><span style='background:$color; padding:5px 10px; border-radius:10px; display:inline-block;'>" . e($m['message']) . "</span></div>";
                            }
                        ?>
                    </div>
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="request_id" value="<?php echo $rid; ?>">
                        <textarea name="message" placeholder="Type message..." rows="2" maxlength="500" required></textarea>
                        <button type="submit" name="send_msg" class="btn btn-primary">Send</button>
                    </form>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:#666;">No enrollments found.</p>
            <?php endif; ?>
        </div>

        <div class="box">
            <h3>Recommended for You</h3>
            <p style="font-size:12px; color:#666; margin-bottom:15px;">Explore mentors you haven't joined yet:</p>
            <?php if(count($suggested) > 0): ?>
                <?php foreach($suggested as $s): ?>
                    <div class="mentor-card">
                        <strong><?php echo e($s['skill_name']); ?></strong>
                        <div style="font-size:13px; color:#666;">Mentor: <?php echo e($s['first_name'] . " " . $s['last_name']); ?></div>
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="mentor_skill_id" value="<?php echo (int)$s['id']; ?>">
                            <input type="hidden" name="learner_note" value="Hi, I want to learn this!">
                            <button type="submit" name="request_skill" class="btn btn-outline" style="width:100%; margin-top:5px;">Join Mentor</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="font-size:13px; color:#999;">No new courses to suggest right now.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleChat(id) {
    var chat = document.getElementById('chat-' + id);
    chat.style.display = (chat.style.display === "none") ? "block" : "none";
    if (chat.style.display === "block") {
        var msgArea = document.getElementById('msg-area-' + id);
        msgArea.scrollTop = msgArea.scrollHeight;
    }
}
</script>

</body>
</html>
