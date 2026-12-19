<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class ConversationService
{
    public function listForAdmin(int $brandId, int $userId, int $perPage = 20): LengthAwarePaginator
    {
        return Conversation::forBrand($brandId)
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(min(max($perPage, 1), 50));
    }

    public function create(int $brandId, User $admin, ?string $title = null): Conversation
    {
        $conversation = new Conversation([
            'title' => $title ? Str::limit(trim($title), 120, '...') : 'New conversation',
        ]);
        $conversation->brand_id = $brandId;
        $conversation->user_id = $admin->id;
        $conversation->last_message_at = now();
        $conversation->save();

        return $conversation;
    }

    public function findOwned(int $brandId, int $userId, int $conversationId): Conversation
    {
        return Conversation::forBrand($brandId)
            ->where('user_id', $userId)
            ->whereKey($conversationId)
            ->firstOrFail();
    }

    public function generateTitle(string $firstMessage): string
    {
        $singleLine = preg_replace('/\s+/', ' ', trim($firstMessage)) ?? '';
        if ($singleLine === '') {
            return 'New conversation';
        }

        return Str::limit($singleLine, 60, '...');
    }

    /**
     * Return visible UI messages (user and final assistant messages), hiding raw internal tool-call hops.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getVisibleMessages(Conversation $conversation): array
    {
        $messages = $conversation->messages()->get();

        return $messages
            ->filter(function (ConversationMessage $msg): bool {
                if ($msg->role === 'user') {
                    return true;
                }

                // Only show assistant messages that are not pure intermediate tool-call hops
                return $msg->role === 'assistant' && empty($msg->tool_calls);
            })
            ->map(function (ConversationMessage $msg): array {
                $metadata = $msg->metadata ?? [];

                return [
                    'id' => $msg->id,
                    'role' => $msg->role,
                    'content' => $msg->content,
                    'status' => $metadata['status'] ?? null,
                    'tool_executions' => $metadata['tool_executions'] ?? [],
                    'artifacts' => $metadata['artifacts'] ?? [],
                    'created_at' => $msg->created_at?->toISOString(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Build bounded Groq-compatible message history without breaking assistant tool_calls / tool result pairs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildLlmHistory(Conversation $conversation, ?int $maxMessages = null): array
    {
        $limit = $maxMessages ?? max(6, (int) config('agent.max_history_messages', 24));

        $all = $conversation->messages()->orderBy('id')->get();
        if ($all->isEmpty()) {
            return [];
        }

        // Group messages into atomic turns so a tool-call assistant message and its tool results stay together
        $groups = [];
        $currentGroup = [];

        foreach ($all as $msg) {
            if ($msg->role === 'user') {
                if ($currentGroup !== []) {
                    $groups[] = $currentGroup;
                }
                $currentGroup = [$msg];
            } else {
                $currentGroup[] = $msg;
            }
        }

        if ($currentGroup !== []) {
            $groups[] = $currentGroup;
        }

        // Keep as many complete recent groups as fit within $limit
        $selectedGroups = [];
        $count = 0;

        for ($i = count($groups) - 1; $i >= 0; $i--) {
            $groupSize = count($groups[$i]);
            if ($count + $groupSize > $limit && $selectedGroups !== []) {
                break;
            }
            array_unshift($selectedGroups, $groups[$i]);
            $count += $groupSize;
        }

        $history = [];
        foreach ($selectedGroups as $group) {
            // Validate tool_call / tool pairs inside the group
            $pendingToolIds = [];
            $groupMessages = [];

            foreach ($group as $msg) {
                if ($msg->role === 'assistant' && ! empty($msg->tool_calls)) {
                    $pendingToolIds = array_map(
                        fn (array $tc): string => (string) ($tc['id'] ?? ''),
                        $msg->tool_calls,
                    );
                    $groupMessages[] = [
                        'role' => 'assistant',
                        'content' => $msg->content,
                        'tool_calls' => $msg->tool_calls,
                    ];
                } elseif ($msg->role === 'tool') {
                    if ($msg->tool_call_id !== null && in_array($msg->tool_call_id, $pendingToolIds, true)) {
                        $groupMessages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $msg->tool_call_id,
                            'content' => (string) ($msg->content ?? '{}'),
                        ];
                    }
                } else {
                    $pendingToolIds = [];
                    $groupMessages[] = [
                        'role' => $msg->role,
                        'content' => (string) ($msg->content ?? ''),
                    ];
                }
            }

            // If an interrupted turn left an assistant tool_calls without all tool results, drop that incomplete tail
            if ($pendingToolIds !== []) {
                $answeredIds = collect($groupMessages)
                    ->where('role', 'tool')
                    ->pluck('tool_call_id')
                    ->all();
                $missing = array_diff($pendingToolIds, $answeredIds);
                if ($missing !== []) {
                    $groupMessages = array_values(array_filter(
                        $groupMessages,
                        fn (array $m): bool => $m['role'] === 'user' || ($m['role'] === 'assistant' && empty($m['tool_calls'])),
                    ));
                }
            }

            foreach ($groupMessages as $gm) {
                $history[] = $gm;
            }
        }

        return $history;
    }

    public function delete(Conversation $conversation): void
    {
        $conversation->delete();
    }
}
