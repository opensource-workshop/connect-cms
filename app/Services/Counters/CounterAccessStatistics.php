<?php

namespace App\Services\Counters;

use App\Models\User\Counters\Counter;
use App\Utilities\Request\BotDetector;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CounterAccessStatistics
{
    public const INVESTIGATION_HOURS = 24;
    public const USER_AGENT_LIMIT = 500;
    private const USER_AGENT_MAX_BYTES = 512;
    private const DISPLAY_LIMIT = 20;
    private const CANDIDATE_LIMIT = 5;
    private const COMMON_PRODUCTS = [
        'mozilla', 'applewebkit', 'gecko', 'khtml', 'safari', 'mobilesafari', 'version', 'mobile',
        'chrome', 'chromium', 'crios', 'firefox', 'fxios', 'edg', 'edge', 'edga', 'edgios',
        'opr', 'opera', 'samsungbrowser', 'msie', 'trident', 'ucbrowser', 'vivaldi',
        'windows', 'android', 'linux', 'macintosh', 'iphone', 'ipad', 'cpu', 'darwin',
        'webkit', 'cfnetwork', 'webview', 'electron', 'gsa', 'fban', 'fbav', 'instagram', 'line',
    ];

    /**
     * 日別件数を更新するトランザクション内で、カウンターのロック取得後に記録する。
     */
    public function recordUserAgent(int $counter_id, CarbonImmutable $at, string $user_agent): void
    {
        $investigation = $this->state($counter_id)
            ->where('started_at', '<=', $at)->where('ends_at', '>', $at);
        $run_id = $investigation->value('run_id');
        if (!$run_id) {
            return;
        }

        $state = $investigation->where('run_id', $run_id)->lockForUpdate()->first();
        if (!$state || $state->ends_at <= now()->toDateTimeString()) {
            return;
        }

        if (strlen($user_agent) > self::USER_AGENT_MAX_BYTES || preg_match('/\p{C}/u', $user_agent) !== 0) {
            $this->state($counter_id)->increment('unavailable_count');
            return;
        }

        $agents = $this->agents($counter_id);
        $fingerprint = hash('sha256', $user_agent);
        if ((clone $agents)->where('fingerprint', $fingerprint)->increment('access_count')) {
            return;
        }
        if ($state->user_agent_count >= self::USER_AGENT_LIMIT) {
            $this->state($counter_id)->increment('unavailable_count');
            return;
        }

        $agents->insert([
            'counter_id' => $counter_id,
            'fingerprint' => $fingerprint,
            'user_agent' => $user_agent,
            'access_count' => 1,
        ]);
        $this->state($counter_id)->increment('user_agent_count');
    }

    public function start(int $counter_id): void
    {
        DB::transaction(function () use ($counter_id) {
            Counter::withCounterBucket()->lockForUpdate()->findOrFail($counter_id);
            $state = $this->state($counter_id)->first();
            $now = now()->toImmutable();
            if ($state && $state->ends_at > $now->toDateTimeString()) {
                throw ValidationException::withMessages(['investigation_counter_id' => 'このカウンターは計測中です。停止してから開始してください。']);
            }

            $ends_at = $now->addHours(self::INVESTIGATION_HOURS);
            $this->agents($counter_id)->delete();
            DB::table('counter_investigations')->updateOrInsert(['counter_id' => $counter_id], [
                'run_id' => (string)Str::uuid(),
                'started_at' => $now,
                'ends_at' => $ends_at,
                'user_agent_count' => 0,
                'unavailable_count' => 0,
            ]);
        }, 3);
    }

    public function stop(int $counter_id, string $run_id): bool
    {
        $now = now()->toImmutable();
        return $this->state($counter_id)->where('run_id', $run_id)->where('ends_at', '>', $now)->update([
            'ends_at' => $now,
        ]) > 0;
    }

    /**
     * 画面表示とプレビューは同じ観測結果を参照する。
     */
    public function investigation(int $counter_id, array $saved, ?array $proposed = null): ?array
    {
        $snapshot = DB::transaction(function () use ($counter_id) {
            $state = $this->state($counter_id)->sharedLock()->first();
            $now = now()->toDateTimeString();
            if (!$state) {
                return null;
            }

            $counter = Counter::withCounterBucket()->find($state->counter_id);
            if (!$counter) {
                return null;
            }

            return [
                'state' => $state,
                'counter' => $counter,
                'active' => $state->ends_at > $now,
                'agents' => $this->agents($counter_id)
                    ->orderByDesc('access_count')->orderBy('fingerprint')->get(),
            ];
        }, 3);

        if (!$snapshot) {
            return null;
        }

        $agents = $snapshot['agents'];
        $eligible_agents = $agents->reject(function ($agent) use ($saved) {
            return BotDetector::isBot($agent->user_agent, $saved['keywords'], $saved['empty_as_bot']);
        });
        $matched = $proposed === null ? collect() : $eligible_agents->filter(function ($agent) use ($proposed) {
            return BotDetector::isBot($agent->user_agent, $proposed['keywords'], $proposed['empty_as_bot']);
        });
        $snapshot['keyword_candidates'] = $this->keywordCandidates($eligible_agents);
        $snapshot['matched_count'] = (int)$matched->sum('access_count');
        $snapshot['matched_agents'] = $matched->take(self::DISPLAY_LIMIT);
        $snapshot['has_more_matches'] = $matched->count() > self::DISPLAY_LIMIT;
        $snapshot['available_count'] = (int)$agents->sum('access_count');
        $snapshot['has_more_agents'] = $agents->count() > self::DISPLAY_LIMIT;
        $snapshot['agents'] = $agents->take(self::DISPLAY_LIMIT);

        return $snapshot;
    }

    /**
     * 各ブラウザ情報から共通製品名を除いた最初の製品名を拾い、計測結果全体で一致件数を数える。
     */
    private function keywordCandidates(Collection $agents): array
    {
        $keywords = [];
        foreach ($agents as $agent) {
            preg_match_all('~(?:^|[\s(;])([A-Za-z][A-Za-z0-9_.-]{2,63})/[0-9]~', $agent->user_agent, $products);
            foreach ($products[1] as $product) {
                $key = strtolower($product);
                if (!in_array($key, self::COMMON_PRODUCTS, true)) {
                    $keywords[$key] = $keywords[$key] ?? $product;
                    break;
                }
            }
        }

        $candidates = [];
        foreach ($keywords as $keyword) {
            $matches = $agents->filter(function ($agent) use ($keyword) {
                return BotDetector::matchesKeyword($agent->user_agent, $keyword);
            });
            $candidates[] = [
                'keyword' => $keyword,
                'count' => (int)$matches->sum('access_count'),
                'example' => $matches->first()->user_agent,
            ];
        }
        usort($candidates, function ($left, $right) {
            return ($right['count'] <=> $left['count']) ?: strcasecmp($left['keyword'], $right['keyword']);
        });

        return array_slice($candidates, 0, self::CANDIDATE_LIMIT);
    }

    /**
     * カウンターの削除トランザクション内で、そのカウンターの計測結果を削除する。
     */
    public function deleteForCounter(int $counter_id): void
    {
        $this->state($counter_id)->delete();
        $this->agents($counter_id)->delete();
    }

    private function state(int $counter_id): Builder
    {
        return DB::table('counter_investigations')->where('counter_id', $counter_id);
    }

    private function agents(int $counter_id): Builder
    {
        return DB::table('counter_investigation_user_agents')->where('counter_id', $counter_id);
    }
}
