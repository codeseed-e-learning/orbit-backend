<?php

namespace Modules\ProjectManagement\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Modules\ProjectManagement\Entities\Project;
use Modules\ProjectManagement\Entities\Sprint;
use Modules\TicketManagement\Entities\Ticket;

class SprintController extends Controller
{
    /**
     * Get project sprints
     */
    public function getProjectSprints(Request $request, string $projectUuid): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprints = Sprint::where('project_id', $project->id)
                ->with(['tickets'])
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Sprints retrieved successfully',
                'data' => $sprints,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sprints: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a new sprint
     */
    public function createSprint(Request $request, string $projectUuid): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            // Check if project methodology is scrum
            if ($project->methodology !== 'scrum') {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprints can only be created for Scrum projects. This project is a ' . ucfirst($project->methodology) . ' project.',
                ], 422);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'goal' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // Create sprint
            $sprint = Sprint::create([
                'uuid' => \Illuminate\Support\Str::uuid(),
                'project_id' => $project->id,
                'name' => $request->name,
                'description' => $request->description,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'goal' => $request->goal,
                // 'status' => 'new', // Let database use default
                'created_by' => $user->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sprint created successfully',
                'data' => $sprint,
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get specific sprint
     */
    public function getSprint(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->with(['tickets', 'tickets.assignee'])
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Sprint retrieved successfully',
                'data' => $sprint,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update sprint
     */
    public function updateSprint(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|required|string|max:255',
                'description' => 'nullable|string',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'goal' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // Update sprint
            $sprint->update($request->only([
                'name', 'description', 'start_date', 'end_date', 'goal'
            ]));

            return response()->json([
                'success' => true,
                'message' => 'Sprint updated successfully',
                'data' => $sprint,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete sprint
     */
    public function deleteSprint(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            // Check if sprint is active
            if ($sprint->status === 'active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete an active sprint',
                ], 422);
            }

            // Remove sprint from tickets
            Ticket::where('sprint_id', $sprint->id)->update(['sprint_id' => null]);

            // Delete sprint
            $sprint->delete();

            return response()->json([
                'success' => true,
                'message' => 'Sprint deleted successfully',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Start sprint
     */
    public function startSprint(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            // Check if another sprint is already active
            $activeSprint = Sprint::where('project_id', $project->id)
                ->where('status', 'active')
                ->where('id', '!=', $sprint->id)
                ->first();

            if ($activeSprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Another sprint is already active',
                ], 422);
            }

            // Update sprint status
            $sprint->update([
                'status' => 'active',
                'start_date' => $sprint->start_date ?? now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sprint started successfully',
                'data' => $sprint,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to start sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete sprint
     */
    public function completeSprint(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            if ($sprint->status !== 'active') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only active sprints can be completed',
                ], 422);
            }

            // Update sprint status
            $sprint->update([
                'status' => 'completed',
                'end_date' => $sprint->end_date ?? now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Sprint completed successfully',
                'data' => $sprint,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get sprint tickets
     */
    public function getSprintTickets(Request $request, string $projectUuid, string $sprintId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            $tickets = Ticket::where('sprint_id', $sprint->id)
                ->with(['assignee', 'reporter'])
                ->get();

            return response()->json([
                'success' => true,
                'message' => 'Sprint tickets retrieved successfully',
                'data' => $tickets,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve sprint tickets: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add ticket to sprint
     */
    public function addTicketToSprint(Request $request, string $projectUuid, string $sprintId, string $ticketId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            $ticket = Ticket::where('uuid', $ticketId)
                ->where('project_id', $project->id)
                ->first();

            if (!$ticket) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ticket not found',
                ], 404);
            }

            // Check if ticket is already in a sprint
            if ($ticket->sprint_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ticket is already in a sprint',
                ], 422);
            }

            // Add ticket to sprint
            $ticket->update(['sprint_id' => $sprint->id]);

            return response()->json([
                'success' => true,
                'message' => 'Ticket added to sprint successfully',
                'data' => $ticket,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add ticket to sprint: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove ticket from sprint
     */
    public function removeTicketFromSprint(Request $request, string $projectUuid, string $sprintId, string $ticketId): JsonResponse
    {
        try {
            $user = Auth::user();

            // Find project and verify access
            $project = Project::where('uuid', $projectUuid)->first();
            if (!$project) {
                return response()->json([
                    'success' => false,
                    'message' => 'Project not found',
                ], 404);
            }

            if (!$project->users()->where('users.id', $user->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this project',
                ], 403);
            }

            $sprint = Sprint::where('project_id', $project->id)
                ->where('id', $sprintId)
                ->first();

            if (!$sprint) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sprint not found',
                ], 404);
            }

            $ticket = Ticket::where('uuid', $ticketId)
                ->where('project_id', $project->id)
                ->where('sprint_id', $sprint->id)
                ->first();

            if (!$ticket) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ticket not found in this sprint',
                ], 404);
            }

            // Remove ticket from sprint
            $ticket->update(['sprint_id' => null]);

            return response()->json([
                'success' => true,
                'message' => 'Ticket removed from sprint successfully',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove ticket from sprint: ' . $e->getMessage(),
            ], 500);
        }
    }
}