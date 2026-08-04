<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Helpers\APIHelpers;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\Projects;
use App\Models\ProjectMilestone;
use App\Models\ProjectUpdate;
use App\Models\ProjectUpdateComment;
use App\Models\ProjectActivity;
use App\Models\ProjectResource;
use App\Models\User;

class ProjectsController extends Controller
{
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
    private function notifyProjectRecipients(Projects $project, ?int $actorUserId, string $message, int $dataId, string $type = 'Project Activity', array $overrideMessagesByUserId = []): void
    {
        $recipientIds = $this->getProjectRecipientUserIds($project, $actorUserId);
        if (empty($recipientIds)) return;

        $now = now();
        $rows = [];
        foreach ($recipientIds as $uid) {
            $finalMessage = $overrideMessagesByUserId[$uid] ?? $message;
            $rows[] = [
                'type'         => $type,
                'notification' => $finalMessage,
                'user_id'      => $uid,
                'data_id'      => $dataId,
                'created_at'   => $now,
                'updated_at'   => $now,
            ];
        }

        try {
            \Illuminate\Support\Facades\DB::table('notifications')->insert($rows);
        } catch (\Throwable $e) {
            \Log::error('Project notifications insert failed', [
                'project_id' => $project->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function userNameById($id) {
        if (!$id) return null;
        $u = User::find($id);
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

    private function generateActivityMessage(string $action, string $entityType, array $changes = [], ?string $userEmail = null): string
    {
        $userEmail = $userEmail ?: 'System';
    
        if ($entityType === 'project') {
            switch ($action) {
                case 'created':
                    // Build a detailed creation message including initial fields
                    $p = $changes['project'] ?? [];
                    $status   = $p['status']   ?? 'Backlog';
                    $priority = $p['priority'] ?? 'No priority';
                    $start    = $p['start_date'] ?? null;
                    $target   = $p['target_date'] ?? null;
                    $leadIds  = isset($p['lead_ids']) && is_array($p['lead_ids']) ? $p['lead_ids'] : [];
                    $memberIds = isset($p['member_ids']) && is_array($p['member_ids']) ? $p['member_ids'] : [];
    
                    $parts = [];
                    $parts[] = "status {$status}";
                    $parts[] = "priority {$priority}";
                    if ($start) {
                        $parts[] = 'start date ' . date('M d', strtotime($start));
                    }
                    if ($target) {
                        $parts[] = 'target date ' . date('M d', strtotime($target));
                    }
                    if (!empty($leadIds)) {
                        $parts[] = count($leadIds) . ' lead' . (count($leadIds) === 1 ? '' : 's');
                    }
                    if (!empty($memberIds)) {
                        $parts[] = count($memberIds) . ' member' . (count($memberIds) === 1 ? '' : 's');
                    }
    
                    $details = !empty($parts) ? (' with ' . implode(', ', $parts)) : '';
                    return "{$userEmail} created the project{$details}.";
    
                case 'updated': {
                    $changed = $changes['changed'] ?? [];
    
                    // Description change
                    if (array_key_exists('description', $changed)) {
                        return "{$userEmail} updated the project description";
                    }
    
                    // Status change (from → to)
                    if (array_key_exists('status', $changed)) {
                        $st = $changed['status'];
                        if (is_array($st)) {
                            $from = $st['from'] ?? 'Backlog';
                            $to   = $st['to']   ?? 'Backlog';
                            return "{$userEmail} changed status from {$from} to {$to}";
                        }
                        return "{$userEmail} changed status to {$st}";
                    }
    
                    // Priority
                    if (array_key_exists('priority', $changed)) {
                        $pr = $changed['priority'];
                        if (is_array($pr)) {
                            $from = $pr['from'] ?? 'No priority';
                            $to   = $pr['to']   ?? $from;
                            return "{$userEmail} changed priority from {$from} to {$to}.";
                        }
                        return "{$userEmail} changed priority to {$pr}.";
                    }
    
                    // Start date
                    if (array_key_exists('start_date', $changed)) {
                        $sd = $changed['start_date'];
                        if (is_array($sd)) {
                            $from = $sd['from'] ?? null;
                            $to   = $sd['to']   ?? null;
                            $fromFmt = $from ? date('M d', strtotime($from)) : 'N/A';
                            $toFmt   = $to ? date('M d', strtotime($to)) : 'N/A';
                            return "{$userEmail} changed start date from {$fromFmt} to {$toFmt}";
                        }
                        $toFmt = $sd ? date('M d', strtotime($sd)) : 'N/A';
                        return "{$userEmail} set start date to {$toFmt}";
                    }
    
                    // Target date
                    if (array_key_exists('target_date', $changed)) {
                        $td = $changed['target_date'];
                        if (is_array($td)) {
                            $from = $td['from'] ?? null;
                            $to   = $td['to']   ?? null;
                            $fromFmt = $from ? date('M d', strtotime($from)) : 'N/A';
                            $toFmt   = $to ? date('M d', strtotime($to)) : 'N/A';
                            return "{$userEmail} changed target date from {$fromFmt} to {$toFmt}";
                        }
                        $toFmt = $td ? date('M d', strtotime($td)) : 'N/A';
                        return "{$userEmail} changed target date to {$toFmt}";
                    }
    
                    if (array_key_exists('lead_ids', $changed)) return "{$userEmail} updated leads";
                    if (array_key_exists('member_ids', $changed)) return "{$userEmail} updated members";
                    return "{$userEmail} updated the project";
                }
    
                case 'status_changed': {
                    $fromStatus = $changes['from'] ?? 'Backlog';
                    $toStatus   = $changes['to']   ?? 'Backlog';
                    return "{$userEmail} changed status from {$fromStatus} to {$toStatus}";
                }
    
                case 'milestone_created': {
                    $milestoneName = $changes['name'] ?? 'milestone';
                    return "Milestone {$milestoneName} completed";
                }
    
                case 'milestone_updated':
                    return "{$userEmail} updated a milestone";
    
                case 'milestone_deleted':
                    return "{$userEmail} deleted a milestone";
    
                case 'member_added': {
                    $memberName = $changes['member_name'] ?? 'member';
                    return "{$userEmail} added member {$memberName}";
                }
    
                case 'lead_changed': {
                    $oldLead = $changes['old_lead'] ?? 'previous lead';
                    $newLead = $changes['new_lead'] ?? 'new lead';
                    return "{$userEmail} changed lead from {$oldLead} to {$newLead}.";
                }
    
                case 'priority_set': {
                    $priority = $changes['priority'] ?? 'priority';
                    return "{$userEmail} changed priority from No priority to {$priority}";
                }
    
                case 'status_set': {
                    $status = $changes['status'] ?? 'status';
                    return "{$userEmail} changed status from Backlog to {$status}";
                }
            }
    
            return "{$userEmail} made changes";
        }
    
        if ($entityType === 'issue') {
            if ($action === 'created') return "{$userEmail} created the issue";
    
            if ($action === 'updated') {
                $changed = $changes['changed'] ?? [];
                $pick = null;
                foreach (['status','priority','assignee_id','milestone_id','title','description'] as $k) {
                    if (array_key_exists($k, $changed)) { $pick = $k; break; }
                }
                if (!$pick) return "{$userEmail} updated the issue";
    
                if ($pick === 'status') {
                    $st = $changed['status'];
                    if (is_array($st)) {
                        $from = $st['from'] ?? 'Backlog';
                        $to   = $st['to']   ?? 'Backlog';
                        return "{$userEmail} changed status from {$from} to {$to}";
                    }
                    return "{$userEmail} changed status to {$st}";
                }
    
                if ($pick === 'priority') {
                    $pr = $changed['priority'];
                    if (is_array($pr)) {
                        $from = $pr['from'] ?? 'Medium';
                        $to   = $pr['to']   ?? 'Medium';
                        return "{$userEmail} changed priority from {$from} to {$to}";
                    }
                    return "{$userEmail} changed priority to {$pr}";
                }
    
                if ($pick === 'assignee_id') {
                    $as = $changed['assignee_id'];
                    if (is_array($as)) {
                        $fromName = !empty($as['from']) ? ($this->userNameById($as['from']) ?? 'Unassigned') : 'Unassigned';
                        $toName   = !empty($as['to'])   ? ($this->userNameById($as['to'])   ?? 'Unassigned') : 'Unassigned';
                        return "{$userEmail} changed assignee from {$fromName} to {$toName}";
                    }
                    $toName = $as ? ($this->userNameById($as) ?? 'Unassigned') : 'Unassigned';
                    return "{$userEmail} changed assignee to {$toName}";
                }
    
                if ($pick === 'milestone_id') {
                    $ms = $changed['milestone_id'];
                    if (is_array($ms)) {
                        $fromName = !empty($ms['from']) ? ($this->milestoneNameById($ms['from']) ?? 'No milestone') : 'No milestone';
                        $toName   = !empty($ms['to'])   ? ($this->milestoneNameById($ms['to'])   ?? 'No milestone') : 'No milestone';
                        return "{$userEmail} changed milestone from {$fromName} to {$toName}";
                    }
                    $toName = $ms ? ($this->milestoneNameById($ms) ?? 'No milestone') : 'No milestone';
                    return "{$userEmail} changed milestone to {$toName}";
                }
    
                if ($pick === 'title') {
                    $ti = $changed['title'];
                    if (is_array($ti)) {
                        $from = $ti['from'] ?? '';
                        $to   = $ti['to']   ?? '';
                        return "{$userEmail} changed title from \"{$from}\" to \"{$to}\"";
                    }
                    return "{$userEmail} updated title";
                }
    
                if ($pick === 'description') {
                    return "{$userEmail} updated description";
                }
    
                return "{$userEmail} updated the issue";
            }
    
            if ($action === 'status_changed') {
                $fromStatus = $changes['from'] ?? 'Backlog';
                $toStatus   = $changes['to'] ?? 'Backlog';
                return "{$userEmail} changed status from {$fromStatus} to {$toStatus}";
            }
    
            if ($action === 'commented') return "{$userEmail} commented";
    
            return "{$userEmail} made changes";
        }
    
        return "{$userEmail} made changes";
    }

    private function logActivity(Projects $project, ?int $userId, string $action, string $entityType, ?int $entityId, ?string $message = null, array $changes = [], array $overrideMessagesByUserId = [])
    {
        // Prefer displaying actor's first + last name (fallbacks handled in userNameById)
        $actorName = $this->userNameById($userId) ?? 'System';

        $activityMessage = $message ?: $this->generateActivityMessage($action, $entityType, $changes, $actorName);

        $activity = ProjectActivity::create([
            'project_id'  => $project->id,
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType, // 'project' | 'milestone' | 'issue'
            'entity_id'   => $entityId,
            'message'     => $activityMessage,
            'changes'     => empty($changes) ? null : $changes,
        ]);

        // Send notifications to project leads/members (exclude actor)
        $dataId = $entityId ?: $project->id;
        $type = $entityType === 'project' ? 'Project Activity' : ucfirst($entityType) . ' Activity';
        $this->notifyProjectRecipients($project, $userId, $activityMessage, $dataId, $type, $overrideMessagesByUserId);
    }

    private function logIssueActivity(Projects $project, ?int $userId, string $action, int $issueId, ?string $message = null, array $changes = []): void
    {
        $this->logActivity($project, $userId, $action, 'issue', $issueId, $message, $changes);
    }

    public function create(Request $request)
    {
        $data = Validator::make($request->all(), [
            'project_name' => ['required','string','max:255'],
            'summary'      => ['nullable','string','max:500'],
            'priority'     => ['required', Rule::in(['No priority','Low','Medium','High'])],
            'start_date'   => ['nullable','date'],
            'target_date'  => ['nullable','date','after_or_equal:start_date'],
            'description'  => ['nullable','string','max:50000'], // Increased for rich text content
            'lead_ids'     => ['nullable','array'],
            'lead_ids.*'   => ['integer'],
            'member_ids'   => ['nullable','array'],
            'member_ids.*' => ['integer'],
            'status'       => ['nullable', Rule::in(['Backlog','Planned','In Progress','Completed','Canceled'])],
            'milestones'               => ['nullable','array'],
            'milestones.*.name'        => ['required_with:milestones','string','max:255'],
            'milestones.*.description' => ['nullable','string','max:1000'],
            'milestones.*.dueDate'     => ['nullable','date'],
        ])->validate();
    
        // Normalize dates in validated payload (empty string -> null; format to Y-m-d)
        $normDate = function ($v) {
            if ($v === null || $v === '') return null;
            try { return \Carbon\Carbon::parse($v)->format('Y-m-d'); } catch (\Throwable $e) { return null; }
        };
        $data['start_date']  = array_key_exists('start_date', $data)  ? $normDate($data['start_date'])   : null;
        $data['target_date'] = array_key_exists('target_date', $data) ? $normDate($data['target_date'])  : null;
    
        return DB::transaction(function () use ($request, $data, $normDate) {
            $project = new Projects();
            $project->fill([
                'project_name' => $data['project_name'],
                'summary'      => $data['summary']     ?? null,
                'priority'     => $data['priority']    ?? 'No priority',
                'start_date'   => $data['start_date'],
                'target_date'  => $data['target_date'],
                'description'  => $data['description'] ?? null, // This now handles JSON rich text
                'lead_ids'     => $data['lead_ids']    ?? [],
                'member_ids'   => $data['member_ids']  ?? [],
                'status'       => $data['status'] ?? 'Backlog',
            ]);
            $project->save();
    
            if (!empty($data['milestones'])) {
                $insert = [];
                foreach ($data['milestones'] as $m) {
                    $due = $m['dueDate'] ?? null;
                    $due = ($due === '') ? null : $normDate($due);
                    $insert[] = [
                        'project_id'  => $project->id,
                        'name'        => $m['name'],
                        'description' => $m['description'] ?? null,
                        'due_date'    => $due,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ];
                }
                if (!empty($insert)) ProjectMilestone::insert($insert);
            }
    
            // Build per-member notifications like "You were assigned..."
            $actorId = optional($request->user())->id;
            $actorName = $this->userNameById($actorId) ?? 'System';
            $memberIds = is_array($project->member_ids) ? $project->member_ids : (array)$project->member_ids;
            $leadIds = is_array($project->lead_ids) ? $project->lead_ids : (array)$project->lead_ids;
            $allAssignees = array_values(array_unique(array_filter(array_map(function($v){ return (int)$v; }, array_merge($memberIds ?: [], $leadIds ?: [])))));
    
            $overrideMessagesByUser = [];
            $datePart = [];
            if (!empty($project->start_date)) {
                $datePart[] = 'start ' . date('M d', strtotime($project->start_date));
            }
            if (!empty($project->target_date)) {
                $datePart[] = 'target ' . date('M d', strtotime($project->target_date));
            }
            $datesText = !empty($datePart) ? (', ' . implode(', ', $datePart)) : '';
    
            foreach ($allAssignees as $uid) {
                if ($actorId && $uid === $actorId) continue; // do not notify actor
                $overrideMessagesByUser[$uid] = $actorName . ' assigned you to project "' . ($project->project_name ?? 'Project') . '" with status ' . ($project->status ?? 'Backlog') . ', priority ' . ($project->priority ?? 'No priority') . $datesText . '.';
            }
    
            $this->logActivity(
                $project,
                $actorId,
                'created',
                'project',
                $project->id,
                null,
                [
                    'project' => [
                        'project_name' => $project->project_name,
                        'status'       => $project->status,
                        'priority'     => $project->priority,
                        'start_date'   => $project->start_date,
                        'target_date'  => $project->target_date,
                        'lead_ids'     => $project->lead_ids,
                        'member_ids'   => $project->member_ids,
                        'description'  => $project->description, // Include description in activity log
                    ],
                    'milestones_created' => array_map(function($m) {
                        return ['name' => $m['name'], 'due_date' => $m['dueDate'] ?? null];
                    }, $data['milestones'] ?? []),
                ],
                $overrideMessagesByUser
            );
    
            // Log individual member_added activities for each assigned member
            foreach ($memberIds as $mid) {
                if (!$mid) continue;
                $this->logActivity(
                    $project,
                    $actorId,
                    'member_added',
                    'project',
                    $project->id,
                    null,
                    ['member_name' => $this->userNameById($mid) ?? ('User#' . $mid)]
                );
            }
    
            $project->load('milestones');
            return response()->json(APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', $project), 201);
        });
    }

    public function show()
    {
        $projects = Projects::with('milestones')
            ->where('deleted', 0)
            ->orderBy('created_at', 'desc')
            ->get();
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $projects), 200);
    }

    public function showbyid($id)
    {
        $project = Projects::with('milestones')->find($id);
        if ($project) return response()->json(APIHelpers::createAPIResponse(false, 200, '', $project), 200);
        return response()->json(APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', null), 400);
    }

    public function update(Request $request, $id)
    {
        try {
            $project = Projects::find($id);
            if (!$project) return response()->json(APIHelpers::createAPIResponse(true, 404, 'Project not found', null), 404);
    
            $data = Validator::make($request->all(), [
                'project_name' => ['sometimes','required','string','max:255'],
                'summary'      => ['sometimes','nullable','string','max:500'],
                'priority'     => ['sometimes','required', Rule::in(['No priority','Low','Medium','High'])],
                'start_date'   => ['sometimes','nullable','date'],
                'target_date'  => ['sometimes','nullable','date','after_or_equal:start_date'],
                'description'  => ['sometimes','nullable','string','max:50000'], // Increased for rich text content
                'lead_ids'     => ['sometimes','nullable','array'],
                'lead_ids.*'   => ['integer'],
                'member_ids'   => ['sometimes','nullable','array'],
                'member_ids.*' => ['integer'],
                'status'       => ['sometimes','nullable', Rule::in(['Backlog','Planned','In Progress','Completed','Canceled'])],
                'milestones'               => ['sometimes','nullable','array'],
                'milestones.*.id'          => ['sometimes','integer','exists:project_milestones,id'],
                'milestones.*.name'        => ['required_with:milestones','string','max:255'],
                'milestones.*.description' => ['nullable','string','max:1000'],
                'milestones.*.dueDate'     => ['nullable','date'],
                'replace_milestones'       => ['sometimes','boolean'],
            ])->validate();
    
            return DB::transaction(function () use ($request, $project, $data) {
                $changedMap = [];
    
                $normalizeDate = function ($v) {
                    if ($v === null || $v === '') return null;
                    try { return \Carbon\Carbon::parse($v)->format('Y-m-d'); } catch (\Throwable $e) { return (string)$v; }
                };
    
                $normalizeArray = function ($v) {
                    $arr = is_array($v) ? $v : (array)$v;
                    $arr = array_values(array_filter($arr, function ($x) { return $x !== null && $x !== ''; }));
                    sort($arr);
                    return $arr;
                };
    
                // Enhanced description comparison for rich text
                $normalizeDescription = function ($v) {
                    if ($v === null || $v === '') return null;
                    // For rich text JSON, we'll compare the normalized JSON
                    try {
                        $decoded = json_decode($v, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            return json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        }
                    } catch (\Exception $e) {
                        // If not JSON, return as is
                    }
                    return (string)$v;
                };
    
                // Coerce empty strings to null and normalize date format before saving
                if (array_key_exists('start_date', $data)) {
                    $data['start_date'] = $normalizeDate($data['start_date']);
                }
                if (array_key_exists('target_date', $data)) {
                    $data['target_date'] = $normalizeDate($data['target_date']);
                }
    
                $trackFields = ['project_name','summary','priority','start_date','target_date','description','lead_ids','member_ids','status'];
                foreach ($trackFields as $field) {
                    if (!array_key_exists($field, $data)) continue;
    
                    $old = $project->$field;
                    $new = $data[$field];
    
                    $isDifferent = false;
                    if ($field === 'start_date' || $field === 'target_date') {
                        $oldN = $normalizeDate($old);
                        $newN = $normalizeDate($new);
                        $isDifferent = ($oldN !== $newN);
                    } else if ($field === 'lead_ids' || $field === 'member_ids') {
                        $oldN = $normalizeArray($old);
                        $newN = $normalizeArray($new);
                        $isDifferent = ($oldN !== $newN);
                    } else if ($field === 'description') {
                        // Special handling for description (rich text)
                        $oldN = $normalizeDescription($old);
                        $newN = $normalizeDescription($new);
                        $isDifferent = ($oldN !== $newN);
                    } else {
                        $isDifferent = ($old != $new);
                    }
    
                    if ($isDifferent) {
                        $changedMap[$field] = ['from' => $old, 'to' => $new];
                    }
                }
    
                $project->fill(collect($data)->except(['milestones','replace_milestones'])->toArray())->save();
    
                if (!empty($changedMap)) {
                    // Emit a dedicated status_changed activity if status changed
                    if (array_key_exists('status', $changedMap)) {
                        $this->logActivity(
                            $project,
                            optional($request->user())->id,
                            'status_changed',
                            'project',
                            $project->id,
                            null,
                            ['from' => $changedMap['status']['from'] ?? 'Backlog', 'to' => $changedMap['status']['to'] ?? 'Backlog']
                        );
                        unset($changedMap['status']);
                    }
    
                    // Log description changes separately for better tracking
                    if (array_key_exists('description', $changedMap)) {
                        $this->logActivity(
                            $project,
                            optional($request->user())->id,
                            'updated',
                            'project',
                            $project->id,
                            null,
                            ['changed' => ['description' => $changedMap['description']]]
                        );
                        unset($changedMap['description']);
                    }
    
                    // Log remaining field changes as a generic 'updated'
                    if (!empty($changedMap)) {
                        $this->logActivity(
                            $project,
                            optional($request->user())->id,
                            'updated',
                            'project',
                            $project->id,
                            null,
                            ['changed' => $changedMap]
                        );
                    }
                }
    
                if ($request->has('milestones')) {
                    $incoming = collect($data['milestones'] ?? []);
                    $keepIds = [];
    
                    foreach ($incoming as $m) {
                        $due = $m['dueDate'] ?? null;
                        $due = ($due === '') ? null : (function($v){ try { return \Carbon\Carbon::parse($v)->format('Y-m-d'); } catch (\Throwable $e) { return null; } })($due);
    
                        $attrs = [
                            'name'        => $m['name'],
                            'description' => $m['description'] ?? null,
                            'due_date'    => $due,
                        ];
    
                        if (!empty($m['id'])) {
                            $ms = ProjectMilestone::where('project_id', $project->id)->where('id', $m['id'])->first();
                            if ($ms) {
                                $ms->fill($attrs)->save();
                                $diff = array_intersect_key($ms->getChanges(), array_flip(['name','description','due_date']));
                                if (!empty($diff)) {
                                    $this->logActivity($project, optional($request->user())->id, 'milestone_updated', 'milestone', $ms->id, null, ['changed' => $diff]);
                                }
                                $keepIds[] = $ms->id;
                                continue;
                            }
                        }
    
                        $created = ProjectMilestone::create($attrs + ['project_id' => $project->id]);
                        $this->logActivity($project, optional($request->user())->id, 'milestone_created', 'milestone', $created->id, null, ['name' => $created->name, 'due_date' => $created->due_date]);
                        $keepIds[] = $created->id;
                    }
    
                    if ($request->boolean('replace_milestones')) {
                        $toDelete = ProjectMilestone::where('project_id', $project->id)->whereNotIn('id', $keepIds)->get(['id','name','due_date']);
                        ProjectMilestone::where('project_id', $project->id)->whereNotIn('id', $keepIds)->delete();
                        foreach ($toDelete as $dm) {
                            $this->logActivity($project, optional($request->user())->id, 'milestone_deleted', 'milestone', $dm->id, null, ['name' => $dm->name, 'due_date' => $dm->due_date]);
                        }
                    }
                }
    
                $project->load('milestones');
                return response()->json(APIHelpers::createAPIResponse(false, 200, 'Record updated successfully', $project), 200);
            });
        } catch (\Exception $e) {
            Log::error('Project update failed', ['error' => $e->getMessage()]);
            return response()->json(['status' => false, 'message' => Lang::get('messages.400')], 500);
        }
    }

    public function delete($id)
    {
        try {
            $project = Projects::find($id);
            if (!$project) {
                return response()->json([
                    'status' => false,
                    'message' => __('messages.project_not_found')
                ], 404);
            }

            $project->deleted = 1;
            $project->save();

            return response()->json([
                'status' => true,
                'message' => 'Project deleted successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function Projectstatusupdate(Request $request, $id)
    {
        $this->response['status'] = false;
        try {
            $project = Projects::find($id);
            if (!$project) return response()->json(APIHelpers::createAPIResponse(true, 404, 'Project not found', null), 404);

            $data = Validator::make($request->all(), [
                'status' => ['required', Rule::in(['Backlog','Planned','In Progress','Completed','Canceled'])],
            ])->validate();

            $old = $project->status;
            $project->status = $data['status'];
            if ($project->save()) {
                $this->logActivity($project, optional($request->user())->id, 'status_changed', 'project', $project->id, null, ['from' => $old, 'to' => $project->status]);
                return response()->json(['status' => true, 'message' => Lang::get('messages.200')], 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (\Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        }
        return response()->json($this->response);
    }

    public function updates(Projects $project)
    {
        $list = $project->updates()->with(['author', 'comments.author'])->get();
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $list), 200);
    }

    public function storeUpdate(Request $request, Projects $project)
    {
        $data = Validator::make($request->all(), [
            'status' => ['required', Rule::in(['On track','At risk','Off track'])],
            'text'   => ['nullable','string','max:5000'],
        ])->validate();

        $update = ProjectUpdate::create([
            'project_id' => $project->id,
            'user_id'    => optional($request->user())->id,
            'status'     => $data['status'],
            'text'       => $data['text'] ?? null,
        ])->load(['author', 'comments.author']);

        return response()->json(APIHelpers::createAPIResponse(false, 201, 'Update created', $update), 201);
    }

    // UPDATED METHOD TO HANDLE THREADED COMMENTS
    public function storeUpdateComment(Request $request, Projects $project, ProjectUpdate $update)
    {
        abort_unless($update->project_id === $project->id, 404);
    
        $data = Validator::make($request->all(), [
            'text' => ['required','string','max:5000'],
            'parent_comment_id' => ['nullable','integer','exists:project_update_comments,id'],
            'file' => ['nullable','file','max:51200'], // 50MB
        ])->validate();
    
        if (!empty($data['parent_comment_id'])) {
            $parentComment = ProjectUpdateComment::where('id', $data['parent_comment_id'])
                ->where('project_update_id', $update->id)
                ->first();
            if (!$parentComment) {
                return response()->json(APIHelpers::createAPIResponse(true, 400, 'Parent comment not found or does not belong to this update', null), 400);
            }
        }
    
        $fileMeta = [
            'storage_path'  => null,
            'public_url'    => null,
            'original_name' => null,
            'mime_type'     => null,
            'size_bytes'    => null,
        ];
    
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $storedPath = \Storage::disk('public')->putFile('project-comments/'.$project->id.'/updates/'.$update->id, $file);
            $publicUrl  = \Storage::disk('public')->url($storedPath);
            $fileMeta = [
                'storage_path'  => $storedPath,
                'public_url'    => $publicUrl,
                'original_name' => $file->getClientOriginalName(),
                'mime_type'     => $file->getClientMimeType(),
                'size_bytes'    => $file->getSize(),
            ];
        }
    
        // Ensure your ProjectUpdateComment model has these fillables/columns
        $comment = ProjectUpdateComment::create([
            'project_update_id' => $update->id,
            'user_id'           => optional($request->user())->id,
            'text'              => $data['text'],
            'parent_comment_id' => $data['parent_comment_id'] ?? null,
            'file_path'         => $fileMeta['storage_path'],
            'file_url'          => $fileMeta['public_url'],
            'file_name'         => $fileMeta['original_name'],
            'file_mime'         => $fileMeta['mime_type'],
            'file_size'         => $fileMeta['size_bytes'],
        ]);
    
        $full = $update->fresh()->load(['author', 'comments.author']);
        return response()->json(APIHelpers::createAPIResponse(false, 201, 'Comment added', $full), 201);
    }

    public function latestUpdate(Projects $project)
    {
        $u = $project->updates()->with(['author', 'comments.author'])->first();
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $u), 200);
    }

    public function activity(Projects $project)
    {
        $list = $project->activities()
            ->whereIn('entity_type', ['project','milestone']) // exclude 'issue'
            ->with(['actor'])
            ->get();
    
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $list), 200);
    }

    public function timeline(Projects $project)
    {
        $updates = $project->updates()
            ->with(['author','comments.author'])
            ->get()
            ->map(function($u){
                return [
                    'kind' => 'update',
                    'id' => $u->id,
                    'created_at' => $u->created_at,
                    'author' => $u->author,
                    'status' => $u->status,
                    'text' => $u->text,
                    'comments' => $u->comments
                ];
            });
    
        // exclude issue entity activity
        $activities = $project->activities()
            ->whereIn('entity_type', ['project','milestone'])
            ->with(['actor'])
            ->get()
            ->map(function($a){
                return [
                    'kind' => 'activity',
                    'id' => $a->id,
                    'created_at' => $a->created_at,
                    'author' => $a->actor,
                    'action' => $a->action,
                    'entity_type' => $a->entity_type,
                    'entity_id' => $a->entity_id,
                    'message' => $a->message,
                    'changes' => $a->changes,
                ];
            });
    
        // Ensure both are support collections and concatenate instead of merge to avoid type issues
        $updatesColl = collect($updates->all());
        $activitiesColl = collect($activities->all());
        $merged = $updatesColl->concat($activitiesColl)->sortByDesc('created_at')->values();
        return response()->json(APIHelpers::createAPIResponse(false, 200, '', $merged), 200);
    }

    // ISSUE activity + comments using ProjectActivity only
 // App\Http\Controllers\ProjectsController.php
public function issueActivity(Projects $project, int $issueId)
{
    // Activities for this issue
    $activities = \App\Models\ProjectActivity::where('project_id', $project->id)
        ->where('entity_type', 'issue')
        ->where('entity_id', $issueId)
        ->with(['actor'])
        ->orderBy('created_at', 'desc')
        ->get()
        ->map(function ($a) {
            return [
                'kind'         => 'activity',
                'id'           => 'activity_' . $a->id,  // prefixed id for UI uniqueness
                'activity_id'  => $a->id,
                'created_at'   => $a->created_at,
                'author'       => $a->actor,
                'action'       => $a->action,
                'entity_type'  => $a->entity_type,
                'entity_id'    => $a->entity_id,
                'message'      => $a->message,
                'changes'      => $a->changes,
            ];
        });

    // Real comments from issue comments table with numeric comment_id
    $comments = \App\Models\ProjectIssueComment::where('project_id', $project->id)
        ->where('issue_id', $issueId)
        ->with('author')
        ->orderBy('created_at', 'asc')
        ->get()
        ->map(function ($c) {
            return [
                'kind'               => 'comment',
                'id'                 => 'comment_' . $c->id,  // prefixed id for UI uniqueness
                'comment_id'         => $c->id,               // numeric id used by replies
                'created_at'         => $c->created_at,
                'author'             => $c->author,
                'text'               => $c->text,
                'parent_comment_id'  => $c->parent_comment_id,
            ];
        });

    $merged = $activities->merge($comments)->sortByDesc('created_at')->values();
    return response()->json(\App\Helpers\APIHelpers::createAPIResponse(false, 200, '', $merged), 200);
}


public function updateUpdateComment(Request $request, Projects $project, ProjectUpdate $update, ProjectUpdateComment $comment)
{
    abort_unless($update->project_id === $project->id && $comment->project_update_id === $update->id, 404);

    $data = \Validator::make($request->all(), [
        'text'        => ['required','string','max:5000'],
        'remove_file' => ['sometimes','boolean'],
        'file'        => ['sometimes','nullable','file','max:51200'], // 50MB
    ])->validate();

    // Always update text
    $comment->text = $data['text'];

    // If new file uploaded → replace old file and metadata
    if ($request->hasFile('file')) {
        try {
            if (!empty($comment->file_path) && \Storage::disk('public')->exists($comment->file_path)) {
                \Storage::disk('public')->delete($comment->file_path);
            }
        } catch (\Throwable $e) {}

        $file = $request->file('file');
        $storedPath = \Storage::disk('public')->putFile('project-comments/'.$project->id.'/updates/'.$update->id, $file);
        $publicUrl  = \Storage::disk('public')->url($storedPath);

        $comment->file_path = $storedPath;
        $comment->file_url  = $publicUrl;
        $comment->file_name = $file->getClientOriginalName();
        $comment->file_mime = $file->getClientMimeType();
        $comment->file_size = $file->getSize();
    } elseif ($request->boolean('remove_file')) {
        // Remove existing file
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

    $full = $update->fresh()->load(['author', 'comments.author']);
    return response()->json(\App\Helpers\APIHelpers::createAPIResponse(false, 200, 'Comment updated', $full), 200);
}

    public function deleteUpdateComment(Request $request, Projects $project, ProjectUpdate $update, ProjectUpdateComment $comment)
    {
        // Ensure resources belong together
        abort_unless($update->project_id === $project->id && $comment->project_update_id === $update->id, 404);

        // Optional: authorization (only comment owner or admins)
        // if (optional($request->user())->id !== $comment->user_id) abort(403);

        $comment->delete();

        // Return a simple success payload; frontend refreshes the list
        return response()->json(APIHelpers::createAPIResponse(false, 200, 'Comment deleted', true), 200);
    }

  

// List resources
public function resourcesIndex(Projects $project)
{
    $list = $project->resources()
        ->orderBy('created_at', 'desc')
        ->get();

    return response()->json(APIHelpers::createAPIResponse(false, 200, '', $list), 200);
}

// Create resource (link)
public function resourcesStore(Request $request, Projects $project)
{
    $data = \Validator::make($request->all(), [
        'title' => ['required','string','max:255'],
        'url'   => ['required','url','max:2000'],
    ])->validate();

    $res = \App\Models\ProjectResource::create([
        'project_id'    => $project->id,
        'title'         => $data['title'],
        'url'           => $data['url'],
        'uploaded_by'   => optional($request->user())->id, // track who added
    ]);

    try {
        $this->logActivity(
            $project,
            optional($request->user())->id,
            'updated',
            'project',
            $project->id,
            null,
            ['changed' => ['resources' => ['to' => 'added: '.$res->title]]]
        );
    } catch (\Throwable $e) {}

    return response()->json(APIHelpers::createAPIResponse(false, 201, 'Resource created', $res), 201);
}

// Delete resource (removes file from storage if present)
public function resourcesDestroy(Request $request, Projects $project, ProjectResource $resource)
{
    abort_unless((int)$resource->project_id === (int)$project->id, 404);

    $title = $resource->title;

    // attempt to remove stored file if we have a storage_path
    try {
        if (!empty($resource->storage_path) && \Storage::disk('public')->exists($resource->storage_path)) {
            \Storage::disk('public')->delete($resource->storage_path);
        }
    } catch (\Throwable $e) {}

    $resource->delete();

    try {
        $this->logActivity(
            $project,
            optional($request->user())->id,
            'updated',
            'project',
            $project->id,
            null,
            ['changed' => ['resources' => ['to' => 'removed: '.$title]]]
        );
    } catch (\Throwable $e) {}

    return response()->json(APIHelpers::createAPIResponse(false, 200, 'Resource deleted', true), 200);
}

// Upload resource (file)
public function resourcesUpload(Request $request, Projects $project)
{
    $data = \Validator::make($request->all(), [
        'file'  => ['required','file','max:51200'], // 50MB
        'title' => ['nullable','string','max:255'],
    ])->validate();

    $file = $request->file('file');
    
    // Clean and normalize project name for file usage
    $baseProjectName = preg_replace('/[^A-Za-z0-9_]+/', '_', strtolower($project->project_name));
    $folderName = $baseProjectName . '_' . $project->id;

    // Determine file extension and type
    $ext = strtolower($file->getClientOriginalExtension());
    $type = 'file';
    if (in_array($ext, ['jpg','jpeg','png','gif','bmp','webp'])) $type = 'image';
    elseif ($ext === 'pdf') $type = 'pdf';
    elseif (in_array($ext, ['doc','docx','odt','rtf'])) $type = 'doc';

    // Count existing files of this type for the project (by extension or type keyword in file_name)
    $resourcesQuery = \App\Models\ProjectResource::where('project_id', $project->id);
    $resourcesQuery = $resourcesQuery->where(function($q) use ($ext, $type) {
        $q->where('original_name', 'LIKE', '%.'.$ext)
          ->orWhere('file_name', 'LIKE', '%_'.$type.'_%.' . $ext);
    });
    $count = $resourcesQuery->count();
    $index = $count + 1;
    $fileName = "{$baseProjectName}_{$type}_{$index}.{$ext}";

    // Store file under the custom folder and name
    $storedPath = \Storage::disk('public')->putFileAs("project-resources/{$folderName}", $file, $fileName);
    $publicUrl  = \Storage::disk('public')->url($storedPath);

    $res = \App\Models\ProjectResource::create([
        'project_id'    => $project->id,
        'title'         => $data['title'] ?: $fileName,
        'url'           => $publicUrl,
        'storage_path'  => $storedPath,
        'original_name' => $file->getClientOriginalName(),
        'mime_type'     => $file->getClientMimeType(),
        'size_bytes'    => $file->getSize(),
        'uploaded_by'   => optional($request->user())->id,
        'file_name'     => $fileName, // extra tracking field
    ]);

    try {
        $this->logActivity(
            $project,
            optional($request->user())->id,
            'updated',
            'project',
            $project->id,
            null,
            ['changed' => ['resources' => ['to' => 'uploaded: '.$res->title]]]
        );
    } catch (\Throwable $e) {}

    return response()->json(\App\Helpers\APIHelpers::createAPIResponse(false, 201, 'Resource uploaded', $res), 201);
}
}