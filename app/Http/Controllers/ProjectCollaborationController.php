<?php

namespace App\Http\Controllers;

use App\Events\WorkChanged;
use App\Models\Project;
use App\Support\ProjectLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProjectCollaborationController extends Controller
{
    public function links(Request $request, Project $project): RedirectResponse
    {
        $fields = $request->validate(ProjectLinks::rules());
        $project->forceFill($fields)->save();

        return $this->workspace($request, $project, 'Project links saved.');
    }

    public function milestone(Request $request, Project $project, ?int $milestone = null): RedirectResponse
    {
        $fields = $request->validate([
            'title' => ($milestone === null ? '' : 'sometimes|').'required|string|max:160',
            'due_date' => 'nullable|date_format:Y-m-d',
            'status' => ['sometimes', 'required', Rule::in(['pending', 'in_progress', 'in_review', 'completed', 'on_hold'])],
        ]);
        if (!$fields) {
            throw ValidationException::withMessages(['title' => 'Provide milestone details.']);
        }

        DB::transaction(function () use ($project, $milestone, $fields) {
            $items = DB::table('project_milestones')->where('project_id', $project->id);
            $prior = null;
            if ($milestone !== null) {
                $prior = $items->where('id', $milestone)->lockForUpdate()->first();
                abort_unless($prior, 404);
            }
            $now = now();
            $fields['status'] ??= $prior->status ?? 'pending';
            $fields['completed_at'] = $fields['status'] === 'completed' ? ($prior->completed_at ?? $now) : null;
            $fields['updated_at'] = $now;
            if ($prior) {
                if (array_key_exists('due_date',$fields) && $fields['due_date'] !== $prior->due_date) {
                    $fields['days_from_start'] = null;
                }
                $items->update($fields);
            } else {
                DB::table('project_milestones')->insert($fields + ['project_id' => $project->id, 'created_at' => $now]);
            }
            event(new WorkChanged('milestone_updated', $project->user_id, $project->id));
        });

        return $this->workspace($request, $project, $milestone === null ? 'Milestone added.' : 'Milestone updated.');
    }

    public function comment(Request $request, Project $project): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->is_admin || $actor->id === $project->user_id, 404);
        $fields = $request->validate([
            'request_id' => 'required|uuid',
            'body' => 'required|string|max:4000',
            'milestone_id' => ['nullable', 'integer', Rule::exists('project_milestones', 'id')->where('project_id', $project->id)],
            'user_id' => 'missing',
            'project_id' => 'missing',
        ]);
        $fields['request_id'] = strtolower($fields['request_id']);
        DB::transaction(function () use ($fields, $actor, $project) {
            Project::lockForUpdate()->findOrFail($project->id);
            $previous = DB::table('project_comments')->where('project_id', $project->id)
                ->where('request_id', $fields['request_id'])->first();
            if ($previous) {
                if ($previous->body !== $fields['body'] || $previous->user_id !== $actor->id
                    || (int) $previous->milestone_id !== (int) ($fields['milestone_id'] ?? 0)) {
                    throw ValidationException::withMessages(['request_id' => 'This comment changed. Reload before posting.']);
                }
                return;
            }
            DB::table('project_comments')->insert($fields + [
                'user_id' => $actor->id, 'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            event(new WorkChanged($actor->is_admin ? 'studio_comment' : 'customer_comment', $project->user_id, $project->id));
        });

        return $this->workspace($request, $project, 'Comment posted.');
    }

    private function workspace(Request $request, Project $project, string $notice): RedirectResponse
    {
        $params = $request->user()->is_admin ? ['customer' => $project->user_id] : [];
        return to_route('work', $params + ['project' => $project->id])->with('work_notice', $notice);
    }
}
