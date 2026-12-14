<?php
/** Run with php tests/queue-worker.php. WordPress and mail are stubbed. */

define('ABSPATH', __DIR__ . '/');

require __DIR__ . '/../includes/class-config.php';
require __DIR__ . '/../includes/class-database.php';
require __DIR__ . '/../includes/repositories/class-email-queue-repository.php';
require __DIR__ . '/../includes/class-email-queue-processor.php';

class Penalis_Emailer_Email_Template {}
class Penalis_Emailer_Email_Logger {}

class QueueWorkerDatabase {
    public $prefix = 'test_';
    public $lock_available = true;
    public $claims = [];
    public $updated_rows = 1;

    public function prepare($sql, ...$args) {
        return $sql;
    }

    public function get_var($sql) {
        return strpos($sql, 'GET_LOCK') !== false ? (int) $this->lock_available : 1;
    }

    public function query($sql) {
        $this->claims[] = $sql;
        return $this->updated_rows;
    }
}

class QueueWorkerRepository extends Penalis_Emailer_Email_Queue_Repository {
    public $items = [];
    public $attempt = null;
    public $interrupted = false;
    public $failed = 0;

    public function get_pending_batch(int $limit = 30): array {
        return $this->items;
    }

    public function get_next_attempt(): ?int {
        return $this->attempt;
    }

    public function has_processing_items(): bool {
        return $this->interrupted;
    }

    public function fail_interrupted_items(): array {
        $this->interrupted = false;
        return [];
    }

    public function mark_failed(int $id, string $error_message, int $attempts): bool {
        $this->failed++;
        $this->attempt = time() + 300;
        return true;
    }

    public function get_job_summary(string $job_id): array {
        return ['overall' => 'in_progress'];
    }
}

function get_option($option, $default) { return $default; }
function get_userdata($id) { return false; } // Exercise a failed send without calling a mailer.
function wp_next_scheduled($hook) { return $GLOBALS['queue_event']; }
function wp_unschedule_event($timestamp, $hook) { $GLOBALS['queue_event'] = false; return true; }
function wp_schedule_single_event($timestamp, $hook) { $GLOBALS['queue_event'] = $timestamp; return true; }

function queue_expect($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$wpdb = new QueueWorkerDatabase();
$queue_event = false;
$queue = new QueueWorkerRepository();
$worker = new Penalis_Emailer_Email_Queue_Processor($queue, new Penalis_Emailer_Email_Template(), new Penalis_Emailer_Email_Logger());

// A failed final item must schedule its own future retry.
$queue->items = [['id' => 1, 'attempts' => 0, 'user_id' => 1, 'job_id' => 'job']];
queue_expect(1, $worker->process_batch()['failed'], 'The final item fails.');
queue_expect($queue->attempt, $queue_event, 'Schedule the retry even though it is not due yet.');

// An early batch can run with no eligible items.
$queue->items = [];
$queue_event = false;
queue_expect(0, $worker->process_batch()['processed'], 'No work is eligible yet.');
queue_expect($queue->attempt, $queue_event, 'An empty batch must keep its future retry.');

// New work must not wait until the previous retry is due.
$retry_at = $queue_event;
$queue->attempt = time();
$worker->schedule_next_run();
queue_expect(true, $queue_event < $retry_at, 'Move the cron event forward for new recipients.');

// A worker must not send if the queue lock or the item claim is unavailable.
$queue->items = [['id' => 1, 'attempts' => 0, 'user_id' => 1, 'job_id' => 'job']];
$wpdb->lock_available = false;
queue_expect(0, $worker->process_batch()['processed'], 'Another worker holds the queue lock.');
$wpdb->lock_available = true;
$wpdb->updated_rows = 0;
queue_expect(0, $worker->process_batch()['processed'], 'An already claimed item cannot be processed.');
queue_expect(1, $queue->failed, 'An unclaimed item did not enter the send path.');
queue_expect(true, strpos(end($wpdb->claims), "attempts = %d AND status IN ('pending', 'failed') AND next_attempt <= %d") !== false, 'The claim checks the attempt and eligibility atomically.');

// The recurring check can restart an abandoned worker even without pending retries.
$queue->items = [];
$queue->interrupted = true;
$queue->attempt = null;
$queue_event = false;
$worker->check_queue_schedule();
queue_expect(true, $queue_event > time(), 'An interrupted item schedules cleanup.');
$queue_event = false;
$worker->process_batch();
queue_expect(false, $queue->interrupted, 'The next worker clears the interrupted claim.');
queue_expect(false, $queue_event, 'An empty queue does not schedule another batch.');

echo "Queue worker regression checks passed.\n";
