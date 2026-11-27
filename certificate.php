<?php
require_once "auth.php";

$me = require_login('learner');
$requestId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$userId = (int)$me['_id'];

// Only my own accepted request at 100%, whose course and mentor still exist
$req    = find_one('skill_requests', ['_id' => $requestId, 'learner_id' => $userId, 'status' => 'Accepted', 'progress_percent' => ['$gte' => 100]]);
$skill  = ($req && $req['mentor_skill_id'] !== null) ? find_one('mentor_skills', ['_id' => (int)$req['mentor_skill_id']]) : null;
$mentor = $skill ? find_one('users', ['_id' => (int)$skill['mentor_id']]) : null;

if (!$mentor) {
    http_response_code(404);
    die("Certificate not available yet. Please complete 100% of the course. <a href='learner.php'>Back</a>");
}

$data = [
    'skill_name' => $req['skill_name'],
    'l_first'    => $me['first_name'],
    'l_last'     => $me['last_name'],
    'm_first'    => $mentor['first_name'],
    'm_last'     => $mentor['last_name'],
];
?>
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Completion</title>
    <style>
        body { font-family: 'Georgia', serif; background: #f0f0f0; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .certificate-container { 
            width: 800px; padding: 50px; background: white; border: 15px solid #4a6cf7; 
            box-shadow: 0 0 20px rgba(0,0,0,0.2); position: relative; text-align: center;
        }
        .certificate-container::after {
            content: ""; position: absolute; top: 0; left: 0; right: 0; bottom: 0;
            border: 2px solid #4a6cf7; margin: 5px; pointer-events: none;
        }
        .logo { font-size: 30px; font-weight: bold; color: #4a6cf7; margin-bottom: 20px; }
        h1 { font-size: 50px; margin: 10px 0; color: #333; }
        h2 { font-weight: normal; font-style: italic; margin: 20px 0; }
        .learner-name { font-size: 35px; color: #4a6cf7; border-bottom: 2px solid #ccc; display: inline-block; padding: 0 30px; }
        .course-name { font-size: 24px; font-weight: bold; margin: 20px 0; }
        .footer { margin-top: 50px; display: flex; justify-content: space-between; padding: 0 50px; }
        .sig-box { border-top: 1px solid #333; width: 200px; padding-top: 5px; }
        .btn-print { 
            position: fixed; top: 20px; right: 20px; padding: 10px 20px; 
            background: #4a6cf7; color: white; border: none; border-radius: 5px; cursor: pointer;
        }
        @media print { .btn-print { display: none; } body { background: white; } }
    </style>
</head>
<body>

<button class="btn-print" onclick="window.print()">Download / Print PDF</button>

<div class="certificate-container">
    <div class="logo">SkillSwap</div>
    <h2>CERTIFICATE OF COMPLETION</h2>
    <p>This is to certify that</p>
    <div class="learner-name"><?php echo e($data['l_first'] . " " . $data['l_last']); ?></div>
    <p>has successfully completed the course</p>
    <div class="course-name">"<?php echo e($data['skill_name']); ?>"</div>
    <p>on this day of <strong><?php echo date('F d, Y'); ?></strong></p>

    

    <div class="footer">
        <div class="sig-box">
            <strong>SkillSwap Academy</strong><br><small>Official Platform</small>
        </div>
        <div class="sig-box">
            <strong><?php echo e($data['m_first'] . " " . $data['m_last']); ?></strong><br><small>Course Mentor</small>
        </div>
    </div>
</div>

</body>
</html>