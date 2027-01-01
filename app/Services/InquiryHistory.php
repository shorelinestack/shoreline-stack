<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class InquiryHistory
{
    public static function recordChanges(int $id, object $before, array $changes): void
    {
        $activity = [];
        if (isset($changes['status']) && $changes['status'] !== $before->status) {
            $activity[] = "Status changed from {$before->status} to {$changes['status']}.";
        }
        if (array_key_exists('employee_id', $changes) && (int) $changes['employee_id'] !== (int) $before->employee_id) {
            $names = DB::table('users')->whereIn('id', [$before->employee_id, $changes['employee_id']])->pluck('name', 'id');
            $from = $names[$before->employee_id] ?? 'unassigned';
            $to = $names[$changes['employee_id']] ?? 'unassigned';
            $activity[] = "Employee changed from $from to $to.";
        }
        if (array_key_exists('user_id', $changes) && (int) $changes['user_id'] !== (int) $before->user_id) {
            $from = $before->user_id ? '#'.$before->user_id : 'unassigned';
            $to = $changes['user_id'] ? '#'.$changes['user_id'] : 'unassigned';
            $activity[] = "Customer changed from $from to $to.";
        }
        if (array_key_exists('admin_notes', $changes) && $changes['admin_notes'] !== $before->admin_notes) {
            $activity[] = 'Updated the original private notes.';
        }
        if ($activity) {
            self::append($id, ['type' => 'activity', 'body' => implode(' ', $activity)]);
        }
    }

    public static function append(int $id, array $entry): int
    {
        return DB::table('inquiry_history')->insertGetId($entry + [
            'inquiry_id' => $id, 'author_id' => auth()->id(), 'created_at' => now(),
        ]);
    }
}
