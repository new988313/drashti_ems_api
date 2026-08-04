<?php

namespace App\Http\Controllers;

use App\Helpers\APIHelpers;
use App\Models\Projects;
use App\Models\ProjectIssue;
use App\Models\ProjectMilestone;
use App\Models\ProjectActivity;
use App\Models\ProjectIssueComment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProjectIssuesController extends Controller
{
    // Allowed sets
    private const PRIORITIES = ['No priority','Low','Medium','High'];
    private const STATUSES   = ['Backlog','Todo','In Progress','Done','Canceled','Duplicate'];

    // Helpers to resolve display names
    private function userNameById($id) {
        if (!$id) return null;
        $u = \App\Models\User::find($id);
        if (!$u) return null;
        if (!empty($u->firstName)) return trim($u->firstName.' '.($u->lastName ?? ''));
        return $u->name ?? $u->email ?? null;
    }

    private function milestoneNameById($id) {
        if (!$id) return null;
        $m = ProjectMilestone::find($id);
        if (!$m) return null;
        return $m->name ?? $m->title ?? null;
    }

    // Collect unique recipient user IDs (leads + members) excluding the actor if provided
    private function getProjectRecipientUserIds(Projects $project, ?int $excludeUserId = null): array
    {
        $leadIds = is_array($project->lead_ids) ? $project->lead_ids : (array)$project->lead_ids;
        $memberIds = is_array($project->member_ids) ? $project->member_ids : (array)$project->member_ids;
        $ids = array_filter(array_unique(array_map(function ($v) { return (int)$v; }, array_merge($leadIds ?: [], $memberIds ?: []))), function ($v) use ($excludeUserId) {
            return $v > 0 && ($excludeUserId ? $v !== $excludeUserId : true);
        });
        return array_values($ids);
    }

    // Insert notifications for the project recipients
    private function notifyProjectRecipients(Projects $project, ?int $actorUserId, string $message, $data, string $type = 'Issue Activity'): void
    {
        $recipientIds = $this->getProjectRecipientUserIds($project, $actorUserId);
        if (empty($recipientIds)) return;

        $now = now();
        $dataIdValue = is_array($data) ? json_encode($data) : $data;
        $rows = [];
        foreach ($recipientIds as $uid) {
            $rows[] = [
                'type'         => $type,
                'notification' => $message,
                'user_id'      => $uid,
                'data_id'      => $dataIdValue,
                'created_at'   => $now,
                'updated_at'   => $now,
            ];
        }

        try {
            \Illuminate\Support\Facades\DB::table('notifications')->insert($rows);
        } catch (\Throwable $e) {
            \Log::error('Issue notifications insert failed', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // Build a human-readable activity message for issue actions (parity with ProjectsController)
    private function generateIssueActivityMessage(string $action, array $changes = [], ?string $userName = null): string
    {
        $userName = $userName ?: 'System';

        if ($action === 'created') return "$userName created the issue";

        if ($action === 'updated') {
            $changed = $changes['changed'] ?? [];
            $pick = null;
            foreach (['status','priority','assignee_id','milestone_id','title','description'] as $k) {
                if (array_key_exists($k, $changed)) { $pick = $k; break; }
            }
            if (!$pick) return "$userName updated the issue";

            if ($pick === 'status') {
                $st = $changed['status'];
                if (is_array($st)) {
                    $from = $st['from'] ?? 'Backlog';
                    $to   = $st['to']   ?? 'Backlog';
                    return "$userName changed status from $from to $to";
                }
                return "$userName changed status to $st";
            }

            if ($pick === 'priority') {
                $pr = $changed['priority'];
                if (is_array($pr)) {
                    $from = $pr['from'] ?? 'Medium';
                    $to   = $pr['to']   ?? 'Medium';
                    return "$userName changed priority from $from to $to";
                }
                return "$userName changed priority to $pr";
            }

            if ($pick === 'assignee_id') {
                $as = $changed['assignee_id'];
                if (is_array($as)) {
                    $fromName = !empty($as['from']) ? ($this->userNameById($as['from']) ?? 'Unassigned') : 'Unassigned';
                    $toName   = !empty($as['to'])   ? ($this->userNameById($as['to'])   ?? 'Unassigned') : 'Unassigned';
                    return "$userName changed assignee from $fromName to $toName";
                }
                $toName = $as ? ($this->userNameById($as) ?? 'Unassigned') : 'Unassigned';
                return "$userName changed assignee to $toName";
            }

            if ($pick === 'milestone_id') {
                $ms = $changed['milestone_id'];
                if (is_array($ms)) {
                    $fromName = !empty($ms['from']) ? ($this->milestoneNameById($ms['from']) ?? 'No milestone') : 'No milestone';
                    $toName   = !empty($ms['to'])   ? ($this->milestoneNameById($ms['to'])   ?? 'No milestone') : 'No milestone';
                    return "$userName changed milestone from $fromName to $toName";
                }
                $toName = $ms ? ($this->milestoneNameById($ms) ?? 'No milestone') : 'No milestone';
                return "$userName changed milestone to $toName";
            }

            if ($pick === 'title') {
                $ti = $changed['title'];
                if (is_array($ti)) {
                    $from = $ti['from'] ?? '';
                    $to   = $ti['to']   ?? '';
                    return "$userName changed title from \"$from\" to \"$to\"";
                }
                return "$userName updated title";
            }

            if ($pick === 'description') {
                return "$userName updated description";
            }

            return "$userName updated the issue";
        }

        if ($action === 'status_changed') {
            $fromStatus = $changes['from'] ?? 'Backlog';
            $toStatus   = $changes['to'] ?? 'Backlog';
            return "$userName changed status from $fromStatus to $toStatus";
        }

        if ($action === 'commented') return "$userName commented";

        return "$userName made changes";
    }

    // Helper: log issue activity using ProjectActivity only
    private function logIssueActivity(Projects $project, ?int $userId, string $action, int $issueId, ?string $message = null, array $changes = []): void
    {
        $activity = ProjectActivity::create([
            'project_id'  => $project->id,
            'user_id'     => $userId,
            'action'      => $action,          // created | updated | commented | status_changed ...
            'entity_type' => 'issue',          // important
            'entity_id'   => $issueId,
            'message'     => $message,
            'changes'     => empty($changes) ? null : $changes,
        ]);

        // Send notifications to project leads/members (exclude actor)
        $actorName = $this->userNameById($userId) ?? 'System';
        $activityMessage = $message ?: $this->generateIssueActivityMessage($action, $changes, $actorName);
        $this->notifyProjectRecipients($project, $userId, $activityMessage, ['project_id' => $project->id, 'issue_id' => $issueId], 'Issue Activity');
    }

    public function index(Projects $project)
    {
        $issues = $project->issues()
            ->whereNull('parent_issue_id')
            ->with([
                'milestone',
                'subtasks.milestone',
            ])
            ->orderBy('id', 'desc')
            ->get();

        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $issues), 200);
    }

    public function store(Request $request, Projects $project)
    {
        $data = Validator::make($request->all(), [
            'title'        => ['required','string','max:255'],
            'description'  => ['nullable','string'],
            'priority'     => ['nullable', Rule::in(self::PRIORITIES)],
            'status'       => ['nullable', Rule::in(self::STATUSES)],
            'assignee_id'  => ['nullable','integer'],
            'milestone_id' => ['nullable','integer','exists:project_milestones,id'],

            'subtasks'                 => ['nullable','array'],
            'subtasks.*.title'         => ['required_with:subtasks','string','max:255'],
            'subtasks.*.description'   => ['nullable','string'],
            'subtasks.*.priority'      => ['nullable', Rule::in(self::PRIORITIES)],
            'subtasks.*.status'        => ['nullable', Rule::in(self::STATUSES)],
            'subtasks.*.assignee_id'   => ['nullable','integer'],
            'subtasks.*.milestone_id'  => ['nullable','integer','exists:project_milestones,id'],
        ])->validate();

        $issue = DB::transaction(function () use ($project, $data, $request) {
            // Validate parent milestone belongs to this project (if provided)
            if (!empty($data['milestone_id'])) {
                ProjectMilestone::where('project_id', $project->id)
                    ->where('id', $data['milestone_id'])
                    ->firstOrFail();
            }

            // Create parent issue
            $parent = ProjectIssue::create([
                'project_id'      => $project->id,
                'parent_issue_id' => null,
                'milestone_id'    => $data['milestone_id'] ?? null,
                'title'           => $data['title'],
                'description'     => $data['description'] ?? null,
                'priority'        => $data['priority'] ?? 'Medium',
                'status'          => $data['status'] ?? 'Backlog',
                'assignee_id'     => $data['assignee_id'] ?? null,
            ]);

            // Create child issues (subtasks), if any
            if (!empty($data['subtasks']) && is_array($data['subtasks'])) {
                foreach ($data['subtasks'] as $s) {
                    $title = trim((string)($s['title'] ?? ''));
                    if ($title === '') continue;

                    if (!empty($s['milestone_id'])) {
                        ProjectMilestone::where('project_id', $project->id)
                            ->where('id', $s['milestone_id'])
                            ->firstOrFail();
                    }

                    ProjectIssue::create([
                        'project_id'      => $project->id,
                        'parent_issue_id' => $parent->id,
                        'milestone_id'    => $s['milestone_id'] ?? null,
                        'title'           => $title,
                        'description'     => $s['description'] ?? null,
                        'priority'        => $s['priority'] ?? 'Medium',
                        'status'          => $s['status'] ?? 'Backlog',
                        'assignee_id'     => $s['assignee_id'] ?? null,
                    ]);
                }
            }

            // Activity: issue created
            $this->logIssueActivity(
                $project,
                optional($request->user())->id,
                'created',
                $parent->id,
                'Issue created'
            );

            // Reload with relations
            return $parent->load(['milestone', 'subtasks.milestone']);
        });

        return response()->json(APIHelpers::createAPIResponse(false, 201, 'Issue created', $issue), 201);
    }

    public function update(Request $request, Projects $project, ProjectIssue $issue)
    {
        abort_unless($issue->project_id === $project->id, 404);

        // Normalize incoming sub-issues array to "subtasks"
        $payload = $request->all();
        if (!isset($payload['subtasks']) && isset($payload['sub_issues'])) {
            $payload['subtasks'] = $payload['sub_issues'];
        }

        $data = Validator::make($payload, [
            'title'        => ['sometimes','required','string','max:255'],
            'description'  => ['sometimes','nullable','string'],
            'priority'     => ['sometimes', Rule::in(self::PRIORITIES)],
            'status'       => ['sometimes', Rule::in(self::STATUSES)],
            'assignee_id'  => ['sometimes','nullable','integer'],
            'milestone_id' => ['sometimes','nullable','integer','exists:project_milestones,id'],

            // Subtasks upsert support
            'subtasks'                 => ['sometimes','array'],
            'subtasks.*.id'            => ['sometimes','integer','exists:project_issues,id'],
            'subtasks.*.title'         => ['required_with:subtasks','string','max:255'],
            'subtasks.*.description'   => ['nullable','string'],
            'subtasks.*.priority'      => ['nullable', Rule::in(self::PRIORITIES)],
            'subtasks.*.status'        => ['nullable', Rule::in(self::STATUSES)],
            'subtasks.*.assignee_id'   => ['nullable','integer'],
            'subtasks.*.milestone_id'  => ['nullable','integer','exists:project_milestones,id'],
        ])->validate();

        $updated = DB::transaction(function () use ($project, $issue, $data, $request) {
            // Build from/to diffs BEFORE any changes
            $diff = [];
            foreach (['title','description','priority','status','assignee_id','milestone_id'] as $f) {
                if (array_key_exists($f, $data)) {
                    $old = $issue->getOriginal($f);
                    $new = $data[$f];
                    if ($old != $new) {
                        $diff[$f] = ['from' => $old, 'to' => $new];
                    }
                }
            }

            // Validate milestone belongs to project (if provided)
            if (array_key_exists('milestone_id', $data) && !empty($data['milestone_id'])) {
                ProjectMilestone::where('project_id', $project->id)
                    ->where('id', $data['milestone_id'])
                    ->firstOrFail();
            }

            // Update parent
            $parentFields = collect($data)->only([
                'title','description','priority','status','assignee_id','milestone_id'
            ])->toArray();
            if (!empty($parentFields)) {
                $issue->fill($parentFields)->save();
            }

            // Upsert subtasks if provided (no activity for subtasks in this pass)
            if (array_key_exists('subtasks', $data) && is_array($data['subtasks'])) {
                $incoming = $data['subtasks'];
                $keepIds = [];

                foreach ($incoming as $s) {
                    $title = trim((string)($s['title'] ?? ''));
                    if ($title === '') continue;

                    if (!empty($s['milestone_id'])) {
                        ProjectMilestone::where('project_id', $project->id)
                            ->where('id', $s['milestone_id'])
                            ->firstOrFail();
                    }

                    if (!empty($s['id'])) {
                        $child = ProjectIssue::where('project_id', $project->id)
                            ->where('parent_issue_id', $issue->id)
                            ->where('id', $s['id'])
                            ->firstOrFail();

                        $child->fill([
                            'title'        => $title,
                            'description'  => $s['description'] ?? null,
                            'priority'     => $s['priority'] ?? 'Medium',
                            'status'       => $s['status'] ?? 'Backlog',
                            'assignee_id'  => $s['assignee_id'] ?? null,
                            'milestone_id' => $s['milestone_id'] ?? null,
                        ])->save();

                        $keepIds[] = $child->id;
                    } else {
                        $child = ProjectIssue::create([
                            'project_id'      => $project->id,
                            'parent_issue_id' => $issue->id,
                            'milestone_id'    => $s['milestone_id'] ?? null,
                            'title'           => $title,
                            'description'     => $s['description'] ?? null,
                            'priority'        => $s['priority'] ?? 'Medium',
                            'status'          => $s['status'] ?? 'Backlog',
                            'assignee_id'     => $s['assignee_id'] ?? null,
                        ]);

                        $keepIds[] = $child->id;
                    }
                }

                if (!empty($keepIds)) {
                    ProjectIssue::where('project_id', $project->id)
                        ->where('parent_issue_id', $issue->id)
                        ->whereNotIn('id', $keepIds)
                        ->delete();
                } else {
                    ProjectIssue::where('project_id', $project->id)
                        ->where('parent_issue_id', $issue->id)
                        ->delete();
                }
            }

            // Activity: issue updated (only if something changed)
            if (!empty($diff)) {
                $this->logIssueActivity(
                    $project,
                    optional($request->user())->id,
                    'updated',
                    $issue->id,
                    null,
                    ['changed' => $diff]
                );
            }

            return $issue->fresh(['milestone','subtasks.milestone']);
        });

        return response()->json(
            APIHelpers::createAPIResponse(false, 200, 'Issue updated', $updated),
            200
        );
    }

    public function destroy(Projects $project, ProjectIssue $issue)
    {
        abort_unless($issue->project_id === $project->id, 404);
        $issue->delete();
        return response()->json(APIHelpers::createAPIResponse(false, 200, 'Issue deleted', null), 200);
    }

    public function activity(Projects $project, ProjectIssue $issue)
    {
        abort_unless($issue->project_id === $project->id, 404);
    
        // Activities for this issue
        $activities = ProjectActivity::where('project_id', $project->id)
            ->where('entity_type', 'issue')
            ->where('entity_id', $issue->id)
            ->with('actor')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($a) {
                return [
                    'kind'         => 'activity',
                    'id'           => 'activity_' . $a->id,  // Prefix to avoid ID conflicts
                    'activity_id'  => $a->id,                // Keep original activity ID
                    'created_at'   => $a->created_at,
                    'author'       => $a->actor,
                    'action'       => $a->action,
                    'entity_type'  => $a->entity_type,
                    'entity_id'    => $a->entity_id,
                    'message'      => $a->message,
                    'changes'      => $a->changes,
                ];
            });
    
        // Comments for this issue (flat; UI threads by parent_comment_id)
        $comments = ProjectIssueComment::where('project_id', $project->id)
            ->where('issue_id', $issue->id)
            ->with('author')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($c) {
                return [
                    'kind'               => 'comment',
                    'id'                 => 'comment_' . $c->id,  // Prefix to avoid ID conflicts
                    'comment_id'         => $c->id,               // Keep original comment ID
                    'created_at'         => $c->created_at,
                    'author'             => $c->author,
                    'text'               => $c->text,
                    'parent_comment_id'  => $c->parent_comment_id,
                       // include attachment fields so UI can render
            'file_url'           => $c->file_url,          // public URL
            'file_name'          => $c->file_name,
            'file_mime'          => $c->file_mime,
            'file_size'          => $c->file_size,
                ];
            });
    
        $merged = $activities->merge($comments)->sortByDesc('created_at')->values();
    
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $merged), 200);
    }

// POST /projects/{project}/issues/{issue}/comments
public function storeComment(Request $request, Projects $project, ProjectIssue $issue)
{
    abort_unless($issue->project_id === $project->id, 404);

    $validator = Validator::make($request->all(), [
        'text' => ['required','string','max:5000'],
        'parent_comment_id' => [
            'nullable',
            'integer',
            Rule::exists('project_issue_comments', 'id')->where(function ($q) use ($project, $issue) {
                $q->where('project_id', $project->id)
                  ->where('issue_id', $issue->id)
                  ->whereNull('deleted_at');
            }),
        ],
        'file' => ['nullable','file','max:51200'], // 50MB
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status'  => false,
            'code'    => 422,
            'message' => 'Validation failed',
            'errors'  => $validator->errors(),
        ], 422);
    }

    $validated = $validator->validated();

    $fileMeta = [
        'storage_path'  => null,
        'public_url'    => null,
        'original_name' => null,
        'mime_type'     => null,
        'size_bytes'    => null,
    ];

    if ($request->hasFile('file')) {
        try {
            $file = $request->file('file');
            $storedPath = \Storage::disk('public')->putFile('project-comments/'.$project->id.'/issues/'.$issue->id, $file);
            $publicUrl  = \Storage::disk('public')->url($storedPath);
            $fileMeta = [
                'storage_path'  => $storedPath,
                'public_url'    => $publicUrl,
                'original_name' => $file->getClientOriginalName(),
                'mime_type'     => $file->getClientMimeType(),
                'size_bytes'    => $file->getSize(),
            ];
        } catch (\Throwable $e) {
            \Log::error('Issue comment file upload failed', [
                'project_id' => $project->id,
                'issue_id'   => $issue->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    try {
        $comment = \App\Models\ProjectIssueComment::create([
            'project_id'         => $project->id,
            'issue_id'           => $issue->id,
            'user_id'            => optional($request->user())->id,
            'text'               => $validated['text'],
            'parent_comment_id'  => $validated['parent_comment_id'] ?? null,
            'file_path'          => $fileMeta['storage_path'],
            'file_url'           => $fileMeta['public_url'],
            'file_name'          => $fileMeta['original_name'],
            'file_mime'          => $fileMeta['mime_type'],
            'file_size'          => $fileMeta['size_bytes'],
        ])->load('author');
    } catch (\Throwable $e) {
        \Log::error('Issue comment create failed', [
            'project_id' => $project->id,
            'issue_id'   => $issue->id,
            'error'      => $e->getMessage(),
        ]);
        return response()->json(['status' => false, 'code' => 500, 'message' => 'Failed to save comment'], 500);
    }

    // Log activity text-only
    $this->logIssueActivity($project, optional($request->user())->id, 'commented', $issue->id, $validated['text']);

    return response()->json(APIHelpers::createAPIResponse(false, 201, 'Comment added', [
        'kind'               => 'comment',
        'id'                 => 'comment_' . $comment->id,
        'comment_id'         => $comment->id,
        'created_at'         => $comment->created_at,
        'author'             => $comment->author,
        'text'               => $comment->text,
        'parent_comment_id'  => $comment->parent_comment_id,
        'file_url'           => $comment->file_url,
        'file_name'          => $comment->file_name,
        'file_mime'          => $comment->file_mime,
        'file_size'          => $comment->file_size,
    ]), 201);
}

// PUT /projects/{project}/issues/{issue}/comments/{comment}
public function updateComment(Request $request, Projects $project, ProjectIssue $issue, ProjectIssueComment $comment)
{
    abort_unless(
        $issue->project_id === $project->id &&
        $comment->project_id === $project->id &&
        $comment->issue_id === $issue->id,
        404
    );

    // Accept JSON and multipart (POST with _method=PATCH)
    $data = \Validator::make($request->all(), [
        'text'        => ['required','string','max:5000'],
        'remove_file' => ['sometimes','boolean'],
        'file'        => ['sometimes','nullable','file','max:51200'], // 50MB
    ])->validate();

    // Always update text
    $comment->text = $data['text'];

    // If a new file is uploaded, replace existing file and metadata
    if ($request->hasFile('file')) {
        try {
            if (!empty($comment->file_path) && \Storage::disk('public')->exists($comment->file_path)) {
                \Storage::disk('public')->delete($comment->file_path);
            }
        } catch (\Throwable $e) {}

        $file = $request->file('file');
        $storedPath = \Storage::disk('public')->putFile('project-comments/'.$project->id.'/issues/'.$issue->id, $file);
        $publicUrl  = \Storage::disk('public')->url($storedPath);

        $comment->file_path = $storedPath;
        $comment->file_url  = $publicUrl;
        $comment->file_name = $file->getClientOriginalName();
        $comment->file_mime = $file->getClientMimeType();
        $comment->file_size = $file->getSize();
    } elseif ($request->boolean('remove_file')) {
        // Only remove existing file (no new upload)
        try {
            if (!empty($comment->file_path) && \Storage::disk('public')->exists($comment->file_path)) {
                \Storage::disk('public')->delete($comment->file_path);
            }
        } catch (\Throwable $e) {}
        $comment->file_path = null;
        $comment->file_url  = null;
        $comment->file_name = null;
        $comment->file_mime = null;
        $comment->file_size = null;
    }

    $comment->save();

    // Return refreshed activity/comments payload the UI expects
    return $this->activity($project, $issue);
}

// DELETE /projects/{project}/issues/{issue}/comments/{comment}
public function destroyComment(Projects $project, ProjectIssue $issue, ProjectIssueComment $comment)
{
    abort_unless($issue->project_id === $project->id && $comment->project_id === $project->id && $comment->issue_id === $issue->id, 404);

    $comment->delete();

    return response()->json(APIHelpers::createAPIResponse(false, 200, 'Comment deleted', true), 200);
}
}