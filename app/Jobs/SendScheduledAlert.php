<?php

namespace App\Jobs;

use App\Alerts\DueAlert;
use App\Alerts\ScheduledAlert;
use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\UserNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Notifies the recipients of a scheduled alert, once per record. It may run
 * again after a failure: whoever was told already is skipped.
 */
class SendScheduledAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * @param  class-string<ScheduledAlert>  $alertClass
     */
    public function __construct(public string $alertClass) {}

    public function displayName(): string
    {
        return self::class.':'.class_basename($this->alertClass);
    }

    public function handle(): void
    {
        $alert = app($this->alertClass);

        foreach ($alert->due() as $due) {
            foreach ($due->recipients as $user) {
                $this->notifyOnce($alert->type(), $due, $user);
            }
        }
    }

    private function notifyOnce(NotificationType $type, DueAlert $due, User $user): void
    {
        DB::transaction(function () use ($type, $due, $user): void {
            $isNew = DB::table('alert_deliveries')->insertOrIgnore([
                'type' => $type->value,
                'ref_id' => $due->refId,
                'user_id' => $user->id,
                'occurrence' => $due->occurrence,
                'created_at' => now(),
            ]);

            if ($isNew === 1) {
                // Queued before the commit: if the queue is down, the record is
                // rolled back and the next try sends the alert.
                $user->notify((new UserNotification($type, $due->body, $due->refId))->beforeCommit());
            }
        });
    }
}
