<?php
declare(strict_types=1);
namespace App\Services\Chat;
use App\Models\TeamMessage;
use App\Models\TeamChannelMember;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
class TeamMessageQueryService {
    public function getLatestMessagesPerContact(User $actor, User $sellerOwner, Collection $contacts): Collection {
        if ($contacts->isEmpty()) { return collect(); }
        $contactIds = $contacts->pluck('id');
        $subquery = TeamMessage::query()
            ->selectRaw('MAX(id) as max_id')
            ->where('seller_owner_id', $sellerOwner->id)
            ->whereNull('team_channel_id')
            ->where(function ($query) use ($actor, $contactIds) {
                $query->where(function ($b) use ($actor, $contactIds) {
                    $b->where('sender_id', $actor->id)->whereIn('receiver_id', $contactIds);
                })->orWhere(function ($b) use ($actor, $contactIds) {
                    $b->whereIn('sender_id', $contactIds)->where('receiver_id', $actor->id);
                });
            })->groupBy(DB::raw('CASE WHEN sender_id = ' . $actor->id . ' THEN receiver_id ELSE sender_id END'));
        return TeamMessage::query()->whereIn('id', $subquery)->get();
    }
    public function getUnreadCounts(User $actor, User $sellerOwner, Collection $contacts): Collection {
        if ($contacts->isEmpty()) { return collect(); }
        $contactIds = $contacts->pluck('id');
        return TeamMessage::query()
            ->where('seller_owner_id', $sellerOwner->id)
            ->whereNull('team_channel_id')
            ->whereIn('sender_id', $contactIds)
            ->where('receiver_id', $actor->id)->where('is_read', \App\Casts\PostgresCompatibleBoolean::dbVal(false))->selectRaw('sender_id, count(*) as count')->groupBy('sender_id')->pluck('count', 'sender_id');
    }
    public function getLatestMessagesPerChannel(Collection $channels): Collection {
        if ($channels->isEmpty()) { return collect(); }
        $channelIds = $channels->pluck('id');
        $subquery = TeamMessage::query()->selectRaw('MAX(id) as max_id')->whereIn('team_channel_id', $channelIds)->groupBy('team_channel_id');
        return TeamMessage::query()->whereIn('id', $subquery)->get();
    }
    public function getChannelUnreadCounts(User $actor, Collection $channels): Collection {
        if ($channels->isEmpty()) { return collect(); }
        $counts = collect();
        $channelIds = $channels->pluck('id');
        $unreadCounts = TeamMessage::query()
            ->join('team_channel_members', function ($join) use ($actor) {
                $join->on('team_messages.team_channel_id', '=', 'team_channel_members.team_channel_id')->where('team_channel_members.user_id', '=', $actor->id);
            })
            ->whereIn('team_messages.team_channel_id', $channelIds)
            ->where('team_messages.sender_id', '!=', $actor->id)
            ->where(function ($query) {
                $query->whereNull('team_channel_members.last_read_at')->orWhereColumn('team_messages.created_at', '>', 'team_channel_members.last_read_at');
            })->selectRaw('team_messages.team_channel_id, COUNT(*) as count')->groupBy('team_messages.team_channel_id')->pluck('count', 'team_channel_id');
        foreach ($channelIds as $channelId) { $counts->put($channelId, (int) ($unreadCounts[$channelId] ?? 0)); }
        return $counts;
    }
}
