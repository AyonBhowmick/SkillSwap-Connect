<?php
/**
 * SkillSwap Connect - MongoDB setup. Safe to run more than once.
 *   CLI     : php database/setup.php
 *   Browser : http://localhost/SkillSwap-Connect/database/setup.php   (localhost only)
 *
 * Creates the indexes (unique email, lookups) and the default admin
 * (admin@gmail.com / admin1234 - change it after the first login).
 */

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        exit("Forbidden: run this from the server itself (localhost) or the command line.");
    }
    header('Content-Type: text/plain; charset=utf-8');
}

require __DIR__ . '/../db.php';

function out($line) { echo $line . PHP_EOL; }

out("SkillSwap MongoDB setup (database: $dbname)");
out("==========================================");

$indexes = [
    'users'           => [[['email' => 1], ['unique' => true]], [['role' => 1, 'is_active' => 1], []]],
    'mentor_skills'   => [[['mentor_id' => 1], []], [['is_approved' => 1], []]],
    'skill_requests'  => [[['learner_id' => 1, 'mentor_skill_id' => 1], []], [['mentor_skill_id' => 1], []], [['status' => 1], []]],
    'messages'        => [[['request_id' => 1, '_id' => 1], []]],
    'learner_demands' => [[['skill_name' => 1], []], [['learner_id' => 1], []]],
    'sessions'        => [[['expires_at' => 1], ['expireAfterSeconds' => 0]]],   // auto-delete expired sessions
];
foreach ($indexes as $collection => $list) {
    foreach ($list as [$keys, $opts]) {
        $name = col($collection)->createIndex($keys, $opts);
        out("  [ok] index $collection.$name");
    }
}

// Default admin (only if no admin exists yet)
if (col('users')->countDocuments(['role' => 'admin']) === 0) {
    col('users')->insertOne([
        '_id'        => next_id('users'),
        'role'       => 'admin',
        'first_name' => 'Admin',
        'last_name'  => 'User',
        'email'      => 'admin@gmail.com',
        'phone'      => '0000000000',
        'gender'     => 'other',
        'password'   => password_hash('admin1234', PASSWORD_DEFAULT),
        'is_active'  => 1,
        'created_at' => now(),
    ]);
    out("  [ok] default admin created: admin@gmail.com / admin1234  (change it after first login)");
} else {
    out("  [skip] admin already exists");
}

out("");
out("Done.");
