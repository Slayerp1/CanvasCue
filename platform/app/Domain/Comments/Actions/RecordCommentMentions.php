<?php

namespace App\Domain\Comments\Actions;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Str;

class RecordCommentMentions
{
    /**
     * @return EloquentCollection<int, User>
     */
    public function handle(Comment $comment, User $author): EloquentCollection
    {
        $tokens = $this->tokens($comment->body);

        if ($tokens === []) {
            return new EloquentCollection;
        }

        $workspace = $comment->workspace()->firstOrFail();

        $members = $workspace->members()
            ->with('user:id,public_id,name,email')
            ->where('user_id', '!=', $author->id)
            ->get()
            ->pluck('user')
            ->filter()
            ->values();

        $mentionedUsers = new EloquentCollection;

        foreach ($members as $member) {
            $matchedToken = $this->matchedToken($member, $tokens);

            if ($matchedToken === null) {
                continue;
            }

            $comment->mentions()->firstOrCreate([
                'mentioned_user_id' => $member->id,
            ], [
                'workspace_id' => $comment->workspace_id,
                'created_by_user_id' => $author->id,
                'token' => $matchedToken,
            ]);

            $mentionedUsers->push($member);
        }

        return $mentionedUsers->unique('id')->values();
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $body): array
    {
        preg_match_all('/(?<![\\w.])@([A-Za-z0-9][A-Za-z0-9._-]{1,80})/', $body, $matches);

        return collect($matches[1] ?? [])
            ->map(fn (string $token): string => Str::lower($token))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $tokens
     */
    private function matchedToken(User $user, array $tokens): ?string
    {
        $aliases = collect([
            $user->public_id,
            Str::before($user->email, '@'),
            Str::slug($user->name),
            Str::of($user->name)->replaceMatches('/[^A-Za-z0-9]/', '')->lower()->toString(),
        ])
            ->filter()
            ->map(fn (string $alias): string => Str::lower($alias))
            ->unique();

        return $aliases->first(fn (string $alias): bool => in_array($alias, $tokens, true));
    }
}
