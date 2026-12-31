<?php

namespace Tests\Feature;

use App\Events\WorkChanged;
use App\Models\Estimate;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProjectCollaborationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $owner;
    private User $other;
    private Project $project;
    private string $path;
    private string $adminUrl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([WorkChanged::class]);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        $this->project = $this->createProject($this->owner);
        $this->path = '/work/projects/'.$this->project->id;
        $this->adminUrl = '/work?customer='.$this->owner->id.'&project='.$this->project->id;
    }

    private function createProject(User $owner): Project
    {
        $project = Project::create(['user_id' => $owner->id, 'title' => 'Vendor portal']);
        $estimate = $project->estimates()->create([
            'user_id' => $owner->id, 'title' => 'Vendor portal', 'scope' => 'Vendor approvals',
            'terms' => 'On delivery', 'due_date' => today()->addMonth()->toDateString(),
            'amount_cents' => 20000, 'request_id' => (string) Str::uuid(),
        ]);
        $estimate->forceFill(['status' => 'converted', 'decided_at' => now()])->save();

        return $project;
    }

    private function addMilestone(): int
    {
        $this->actingAs($this->admin)->post($this->path.'/milestones', [
            'title' => 'Vendor dashboard preview', 'due_date' => '2030-04-30', 'status' => 'in_review',
        ])->assertRedirect($this->adminUrl)->assertSessionHas('work_notice');

        return DB::table('project_milestones')->sole()->id;
    }

    public function test_links_accept_safe_web_urls_and_can_be_cleared_independently(): void
    {
        $url = $this->path.'/links';
        $fields = ['production_url' => 'https://vendor.example.test/', 'preview_url' => 'http://preview.example.test:8080/review?tab=1'];
        $this->patchJson($url, $fields)->assertUnauthorized();
        $this->actingAs($this->owner)->patch($url, $fields)->assertForbidden();
        $this->actingAs($this->admin)->patch($url, $fields)->assertRedirect($this->adminUrl)->assertSessionHas('work_notice');
        foreach (['javascript:alert(1)', '//preview.example.test', 'https://user:pass@example.test', 'https://user@example.test',
            'http://@example.test', 'ftp://example.test', 'https://example.test/a b'] as $bad) {
            $this->patchJson($url, ['preview_url' => $bad, 'production_url' => $bad])
                ->assertUnprocessable()->assertJsonValidationErrors(['production_url', 'preview_url']);
        }
        $this->assertDatabaseHas('projects', ['id' => $this->project->id] + $fields);
        $this->patch($url, ['preview_url' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', [
            'id' => $this->project->id, 'production_url' => $fields['production_url'], 'preview_url' => null,
        ]);
    }

    public function test_milestones_require_admin_permission_and_cannot_be_moved_between_projects(): void
    {
        $url = $this->path.'/milestones';
        $this->actingAs($this->owner)->post($url, ['title' => 'Approval'])->assertForbidden();
        $id = $this->addMilestone();
        $this->actingAs($this->owner)->patch("$url/$id", ['status' => 'completed'])->assertForbidden();
        $other = $this->createProject($this->other);
        $this->actingAs($this->admin)->patch("/work/projects/$other->id/milestones/$id", ['status' => 'completed'])
            ->assertNotFound();
        $this->patch("$url/$id", ['title' => '', 'status' => 'cancelled', 'due_date' => '2030-04-31'])
            ->assertSessionHasErrors(['title', 'status', 'due_date']);
        $this->assertDatabaseHas('project_milestones', ['id' => $id, 'project_id' => $this->project->id, 'status' => 'in_review']);
        Event::assertDispatchedTimes(WorkChanged::class, 1);
    }

    public function test_completion_time_tracks_first_completion_until_reopened(): void
    {
        $id = $this->addMilestone();
        $url = $this->path.'/milestones/'.$id;
        $this->patch($url, ['status' => 'completed'])->assertRedirect($this->adminUrl);
        $completed = DB::table('project_milestones')->sole()->completed_at;
        $this->assertNotNull($completed);
        $this->travel(1)->hour();
        $this->patch($url, ['title' => 'Review finished', 'due_date' => null, 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_milestones', ['id' => $id, 'completed_at' => $completed, 'due_date' => null]);
        $this->patch($url, ['status' => 'on_hold'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_milestones', ['id' => $id, 'completed_at' => null, 'status' => 'on_hold']);
        Event::assertDispatchedTimes(WorkChanged::class, 4);
        Event::assertDispatched(WorkChanged::class, fn ($e) => $e->type === 'milestone_updated'
            && $e->id === $this->project->id && $e->userId === $this->owner->id);
    }

    public function test_milestones_allow_an_unscheduled_start_and_completed_work_on_entry(): void
    {
        $this->actingAs($this->admin);
        $url = $this->path.'/milestones';
        $this->post($url, ['title' => 'Plan integration'])->assertSessionHasNoErrors();
        $initial = DB::table('project_milestones')->sole();
        $this->assertSame('pending', $initial->status);
        $this->assertNull($initial->due_date);
        $this->assertNull($initial->completed_at);
        $this->post($url, ['title' => 'Workspace setup', 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('project_milestones')->where('title', 'Workspace setup')->value('completed_at'));
        $this->patch("$url/$initial->id", ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_milestones', ['id' => $initial->id, 'status' => 'in_progress', 'title' => 'Plan integration']);
    }

    public function test_project_and_milestone_feedback_are_scoped_and_retries_notify_only_once(): void
    {
        $id = $this->addMilestone();
        $url = $this->path.'/comments';
        $message = ['body' => 'Approved dashboard design', 'milestone_id' => $id, 'request_id' => (string) Str::uuid()];
        $this->actingAs($this->other)->post($url, $message)->assertNotFound();
        $this->actingAs($this->owner);
        $this->post($url, $message)->assertRedirect('/work?project='.$this->project->id)->assertSessionHas('work_notice');
        $this->post($url, $message)->assertSessionHasNoErrors();
        $this->post($url, ['milestone_id' => null] + $message)->assertSessionHasErrors('request_id');
        $this->post($url, ['body' => 'Changed'] + $message)->assertSessionHasErrors('request_id');
        $this->actingAs($this->admin)->post($url, $message)->assertSessionHasErrors('request_id');
        $this->post($url, ['body' => 'Thanks for the review', 'request_id' => (string) Str::uuid()])->assertRedirect($this->adminUrl);
        $this->assertDatabaseCount('project_comments', 2);
        $this->assertDatabaseHas('project_comments', ['user_id' => $this->owner->id, 'project_id' => $this->project->id] + $message);
        $this->assertDatabaseHas('project_comments', ['user_id' => $this->admin->id, 'milestone_id' => null]);
        Event::assertDispatchedTimes(WorkChanged::class, 3);
        foreach (['customer_comment', 'studio_comment'] as $type) {
            Event::assertDispatched(WorkChanged::class, fn ($e) => $e->type === $type
                && $e->id === $this->project->id && $e->userId === $this->owner->id);
        }
    }

    public function test_comments_reject_invalid_fields_and_another_projects_milestone(): void
    {
        $id = $this->addMilestone();
        $other = $this->createProject($this->owner);
        $this->actingAs($this->owner)->postJson("/work/projects/$other->id/comments", [
            'request_id' => 'wrong', 'milestone_id' => $id, 'user_id' => $this->admin->id, 'body' => str_repeat('x', 4001),
        ])->assertUnprocessable()->assertJsonValidationErrors(['request_id', 'milestone_id', 'body', 'user_id']);
        $this->assertDatabaseCount('project_comments', 0);
    }

    public function test_collaboration_data_is_visible_only_in_the_assigned_workspace(): void
    {
        $id = $this->addMilestone();
        $this->patch($this->path.'/links', ['production_url' => 'https://vendor.example.test'])->assertSessionHasNoErrors();
        $this->post($this->path.'/comments', [
            'body' => 'Preview ready for review', 'milestone_id' => $id, 'request_id' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get('/work')->assertInertia(fn (Assert $page) => $page
            ->where('projects.0.production_url', 'https://vendor.example.test')
            ->where('projects.0.milestones.0.title', 'Vendor dashboard preview')
            ->where('projects.0.comments.0.body', 'Preview ready for review')
            ->missing('projects.0.comments.0.request_id'));
        $this->actingAs($this->other)->get('/work?project='.$this->project->id)
            ->assertDontSee('vendor.example.test')->assertDontSee('Vendor dashboard preview')->assertDontSee('Preview ready for review');
    }
}
