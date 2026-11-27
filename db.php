<?php
/**
 * MongoDB connection + small helpers used by every page.
 *
 * Needs: MongoDB server, the PHP "mongodb" extension and `composer install`
 * (mongodb/mongodb library). See README.
 *
 * Collections:
 *   users            {_id:int, role, first_name, last_name, email, phone, gender, password, is_active,
 *                     created_at, learner_profile:{...} | mentor_profile:{...}}
 *   mentor_skills    {_id:int, mentor_id, skill_name, skill_level, description, is_approved, created_at}
 *   skill_requests   {_id:int, learner_id, mentor_skill_id|null, skill_name, description, status,
 *                     progress_percent, is_completed, requested_at}
 *   messages         {_id:int, request_id, sender_id, receiver_id, message, created_at}
 *   learner_demands  {_id:int, learner_id, skill_name, description, created_at}
 *   settings         {_id:"global_notice", value}
 *   counters         {_id:<collection>, seq}   (integer auto-increment ids)
 */

$autoload = __DIR__ . "/vendor/autoload.php";
if (!extension_loaded("mongodb") || !file_exists($autoload)) {
    http_response_code(500);
    die("MongoDB is not set up: enable the PHP 'mongodb' extension and run `composer install` in the project folder. See README.");
}
require_once $autoload;

// Environment variables (optional) override the defaults.
// MONGODB_URI is the name the Vercel MongoDB Atlas integration uses.
$mongoUri = getenv("MONGODB_URI") ?: (getenv("MONGO_URI") ?: "mongodb://127.0.0.1:27017");
$dbname   = getenv("DB_NAME")   ?: "skillswap_db";

try {
    $mongo = new MongoDB\Client($mongoUri, [], [
        // Return plain PHP arrays instead of BSON objects.
        'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
    ]);
    $db = $mongo->selectDatabase($dbname);
    $db->command(['ping' => 1]);
} catch (Throwable $e) {
    http_response_code(500);
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}

/** Get a collection by name. */
function col($name) {
    global $db;
    return $db->selectCollection($name);
}

/** Next integer id for a collection (atomic counter). */
function next_id($collection) {
    $row = col('counters')->findOneAndUpdate(
        ['_id' => $collection],
        ['$inc' => ['seq' => 1]],
        ['upsert' => true, 'returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
    );
    return (int)$row['seq'];
}

/** Current time as a BSON date. */
function now() {
    return new MongoDB\BSON\UTCDateTime();
}

/** Format a BSON date (or null) for display. */
function fmt_date($value, $format = 'd M, Y') {
    if ($value instanceof MongoDB\BSON\UTCDateTime) {
        return $value->toDateTime()->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
    }
    return '';
}

/** Add an "id" key (copy of _id) so templates can keep using $row['id']. */
function with_id($doc) {
    if ($doc === null) return null;
    $doc['id'] = $doc['_id'];
    return $doc;
}

/** Run find() and return a list of documents (each with "id"). */
function find_all($collection, $filter = [], $options = []) {
    $out = [];
    foreach (col($collection)->find($filter, $options) as $doc) {
        $out[] = with_id($doc);
    }
    return $out;
}

/** Run findOne() and return the document (with "id") or null. */
function find_one($collection, $filter, $options = []) {
    return with_id(col($collection)->findOne($filter, $options));
}

/** Map of users by id: [id => user] for the given ids. */
function users_by_id($ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $map = [];
    if ($ids) {
        foreach (find_all('users', ['_id' => ['$in' => $ids]]) as $u) {
            $map[(int)$u['_id']] = $u;
        }
    }
    return $map;
}

/** Map of mentor skills by id: [id => skill]. */
function skills_by_id($ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $map = [];
    if ($ids) {
        foreach (find_all('mentor_skills', ['_id' => ['$in' => $ids]]) as $s) {
            $map[(int)$s['_id']] = $s;
        }
    }
    return $map;
}

/** Ids of all active mentors. */
function active_mentor_ids() {
    $ids = [];
    foreach (col('users')->find(['role' => 'mentor', 'is_active' => 1], ['projection' => ['_id' => 1]]) as $u) {
        $ids[] = (int)$u['_id'];
    }
    return $ids;
}

/** Filter for courses learners may see: approved and owned by an active mentor. */
function visible_skill_filter() {
    return ['is_approved' => 1, 'mentor_id' => ['$in' => active_mentor_ids()]];
}

/**
 * Delete a course. Requests keep existing with mentor_skill_id = null
 * (same as the old SQL "ON DELETE SET NULL").
 */
function delete_skill($skillId, $mentorId = null) {
    $filter = ['_id' => (int)$skillId];
    if ($mentorId !== null) $filter['mentor_id'] = (int)$mentorId;
    if (col('mentor_skills')->deleteOne($filter)->getDeletedCount() > 0) {
        col('skill_requests')->updateMany(['mentor_skill_id' => (int)$skillId], ['$set' => ['mentor_skill_id' => null]]);
        return true;
    }
    return false;
}

/** Delete a request and its chat messages. */
function delete_request($requestId) {
    col('messages')->deleteMany(['request_id' => (int)$requestId]);
    return col('skill_requests')->deleteOne(['_id' => (int)$requestId])->getDeletedCount() > 0;
}

/** Delete a (non-admin) user and everything that belongs to them (old SQL "ON DELETE CASCADE"). */
function delete_user($userId) {
    $userId = (int)$userId;
    if (col('users')->deleteOne(['_id' => $userId, 'role' => ['$ne' => 'admin']])->getDeletedCount() === 0) {
        return false;
    }
    foreach (col('mentor_skills')->find(['mentor_id' => $userId], ['projection' => ['_id' => 1]]) as $s) {
        delete_skill($s['_id']);
    }
    foreach (col('skill_requests')->find(['learner_id' => $userId], ['projection' => ['_id' => 1]]) as $r) {
        delete_request($r['_id']);
    }
    col('messages')->deleteMany(['$or' => [['sender_id' => $userId], ['receiver_id' => $userId]]]);
    col('learner_demands')->deleteMany(['learner_id' => $userId]);
    return true;
}
