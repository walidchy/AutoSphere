<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use App\Services\CustomerUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        $query = DB::table('support_tickets');
        if ($request->is('api/v1/staff/*')) {
            Access::roles($actor, ['support', 'branch_manager']);
            Access::scope($query, $actor);
        } else {
            $query->where('user_id', $actor->id);
        }
        return $query->latest()->orderByDesc('id')->paginate(15, ['id', 'branch_id', 'subject', 'message', 'status', 'created_at']);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|exists:branches,id', 'subject' => 'required|string|max:120', 'message' => 'required|string|max:4000',
        ]);
        $id = DB::table('support_tickets')->insertGetId([...$data, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id], 201);
    }

    public function show(Request $request, int $ticket)
    {
        [$record] = $this->authorizeTicket($request, $ticket);
        return [
            'ticket' => $record,
            'replies' => DB::table('support_replies')->where('support_ticket_id', $ticket)->orderBy('id')
                ->get(['id', 'message', 'from_staff', 'created_at']),
        ];
    }

    public function reply(Request $request, int $ticket)
    {
        [$record, $staff] = $this->authorizeTicket($request, $ticket);
        $data = $request->validate(['message' => 'required|string|max:4000']);
        return DB::transaction(function () use ($request, $record, $staff, $data) {
            $locked = DB::table('support_tickets')->lockForUpdate()->find($record->id);
            abort_if($locked->status === 'closed', 409, 'This ticket is closed.');
            $last = DB::table('support_replies')->where('support_ticket_id', $record->id)->latest('id')->first();
            if ($last && $last->user_id === $request->user()->id && $last->message === $data['message']) {
                return response()->json(['id' => $last->id]);
            }
            $id = DB::table('support_replies')->insertGetId([...$data, 'support_ticket_id' => $record->id,
                'user_id' => $request->user()->id, 'from_staff' => $staff, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('support_tickets')->where('id', $record->id)->update(['status' => $staff ? 'answered' : 'open', 'updated_at' => now()]);
            if ($staff) {
                CustomerUpdates::record($locked->user_id, 'support_reply', ['section' => 'support', 'id' => $record->id]);
            }
            return response()->json(['id' => $id], 201);
        }, 3);
    }

    public function close(Request $request, int $ticket)
    {
        [$record] = $this->authorizeTicket($request, $ticket);
        DB::transaction(function () use ($request, $record) {
            $updated = DB::table('support_tickets')->where('id', $record->id)->where('status', '!=', 'closed')
                ->update(['status' => 'closed', 'updated_at' => now()]);
            if ($updated) {
                Audit::record($request->user(), 'support.closed', 'support_ticket', $record->id, $record->branch_id);
            }
        }, 3);
        return response()->noContent();
    }

    private function authorizeTicket(Request $request, int $ticket): array
    {
        $actor = $request->user();
        $staff = $request->is('api/v1/staff/*');
        $query = DB::table('support_tickets');
        if ($staff) {
            Access::roles($actor, ['support', 'branch_manager']);
            Access::scope($query, $actor);
        } else {
            $query->where('user_id', $actor->id);
        }
        $record = $query->find($ticket, ['id', 'branch_id', 'subject', 'message', 'status', 'created_at', 'updated_at']);
        abort_unless($record, 404);
        return [$record, $staff];
    }
}
