<?php

namespace App\Utilities\Page;

use App\Enums\AreaType;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\Core\Configs;
use Illuminate\Support\Collection;

class CommonAreaFrames
{
    /** @var Page */
    private $page;

    public function __construct(Page $page)
    {
        $this->page = $page;
    }

    /**
     * 現ページで実際に採用される共通エリアフレームを取得する。
     */
    public function getEffectiveCommonAreaFrames(Collection $page_tree, int $area_id): Collection
    {
        $normalized_page_tree = $this->normalizePageTreeForCommonArea($page_tree);
        if ($normalized_page_tree->isEmpty()) {
            return collect();
        }

        if (!$this->isCommonAreaVisibleOnCurrentPage($normalized_page_tree, $area_id)) {
            return collect();
        }

        $page_ids = $normalized_page_tree->pluck('id')->filter()->all();
        if (empty($page_ids)) {
            return collect();
        }

        $effective_page_id = null;
        $effective_frames = collect();
        foreach ($this->queryCommonAreaFrames($page_ids, $area_id) as $frame) {
            if (is_null($effective_page_id)) {
                $effective_page_id = (int)$frame->page_id;
            }

            if ((int)$frame->page_id !== $effective_page_id) {
                break;
            }

            $effective_frames->push($frame);
        }

        return $effective_frames;
    }

    /**
     * 共通エリア判定用にページツリーを正規化する。
     */
    private function normalizePageTreeForCommonArea($page_tree): Collection
    {
        if (empty($page_tree)) {
            return collect();
        }

        // 元の page_tree は壊さず、共通エリア判定用の並びを別コレクションで組み直す。
        $normalized_page_tree = collect($page_tree->all());
        $top_page = Page::getTopPage();
        $language_top_page = $this->getLanguageTopPage();

        // root 系ページは末尾へ正しい順序で付け直すため、いったん除外対象として集める。
        $excluded_page_ids = collect([
            $top_page->id ?? null,
            $language_top_page->id ?? null,
        ])->filter()->map(function ($page_id) {
            return (int)$page_id;
        })->all();

        // 通常の祖先チェーンだけを残し、root 系ページはこの後に付け直す。
        $normalized_page_tree = $normalized_page_tree->filter(function ($tree_page) use ($excluded_page_ids) {
            return !empty($tree_page)
                && !empty($tree_page->id)
                && !in_array((int)$tree_page->id, $excluded_page_ids, true);
        })->values();

        // 表示側の解決順に合わせて、言語トップ -> 全体トップの順で末尾に戻す。
        if (!empty($language_top_page) && !empty($language_top_page->id)) {
            $normalized_page_tree->push($language_top_page);
        }

        if (!empty($top_page) && !empty($top_page->id)) {
            if (empty($language_top_page) || (int)$language_top_page->id !== (int)$top_page->id) {
                $normalized_page_tree->push($top_page);
            }
        }

        return $normalized_page_tree;
    }

    /**
     * 現在ページで共通エリアが描画対象か判定する。
     */
    private function isCommonAreaVisibleOnCurrentPage(Collection $page_tree, int $area_id): bool
    {
        $layout_array = $this->getLayoutArrayForCommonArea($page_tree);

        if ($area_id === AreaType::header) {
            return $layout_array[0] == '1';
        }
        if ($area_id === AreaType::left) {
            return $layout_array[1] == '1';
        }
        if ($area_id === AreaType::right) {
            return $layout_array[2] == '1';
        }
        if ($area_id === AreaType::footer) {
            return $layout_array[3] == '1';
        }

        return false;
    }

    /**
     * 共通エリア判定用のレイアウト配列を取得する。
     */
    private function getLayoutArrayForCommonArea(Collection $page_tree): array
    {
        $layout_array = explode('|', $this->getLayoutForCommonArea($page_tree));
        if (count($layout_array) !== 4) {
            return [1, 1, 1, 1];
        }

        return $layout_array;
    }

    /**
     * 共通エリア判定用のレイアウトを取得する。
     */
    private function getLayoutForCommonArea(Collection $page_tree): string
    {
        $layout_default = config('connect.BASE_LAYOUT_DEFAULT');
        if (empty($this->page)) {
            return $layout_default;
        }

        $layout = null;
        foreach ($page_tree as $tree_page) {
            if (empty($tree_page) || empty($tree_page->layout)) {
                continue;
            }

            if ($tree_page->id != $this->page->id
                && !is_null($tree_page->layout_inherit_flag)
                && (int)$tree_page->layout_inherit_flag === 0) {
                continue;
            }

            $layout = $tree_page->layout;
            break;
        }

        if (empty($layout)) {
            $layout = Configs::getSharedConfigsValue('base_layout', $layout_default);
        }
        if (empty($layout)) {
            $layout = $layout_default;
        }

        return $layout;
    }

    /**
     * 共通エリアの継承候補フレームを取得する。
     */
    private function queryCommonAreaFrames(array $page_ids, int $area_id): Collection
    {
        return Frame::whereIn('frames.page_id', $page_ids)
            ->where('frames.area_id', $area_id)
            ->select('frames.*', 'frames.id as frame_id', 'pages.id as page_id')
            ->join('pages', 'pages.id', '=', 'frames.page_id')
            ->where(function ($query) {
                $query->where('page_only', 0)
                    ->orWhere(function ($query2) {
                        $query2->where('page_only', 1)
                            ->where('page_id', $this->page->id);
                    })
                    ->orWhere('page_only', 2);
            })
            ->orderBy('pages._lft', 'desc')
            ->orderBy('frames.display_sequence', 'asc')
            ->get();
    }

    /**
     * 多言語トップページを取得する。
     */
    private function getLanguageTopPage(): ?Page
    {
        if (empty($this->page) || empty($this->page->permanent_link) || !$this->isLanguageMultiOn()) {
            return null;
        }

        $languages = Configs::getLanguages();
        if (empty($languages)) {
            return null;
        }

        $page_language = $this->getPageLanguageFromPage($languages);
        if (empty($page_language)) {
            return null;
        }

        return Page::where('permanent_link', '/' . $page_language)->first();
    }

    /**
     * ページオブジェクトから言語を取得する。
     */
    private function getPageLanguageFromPage($languages)
    {
        $page_language = null;
        $page_paths = explode('/', $this->page->permanent_link);
        if ($page_paths && is_array($page_paths) && array_key_exists(1, $page_paths)) {
            foreach ($languages as $language) {
                if (trim($language->additional1, '/') == $page_paths[1]) {
                    $page_language = $page_paths[1];
                    break;
                }
            }
        }

        return $page_language;
    }

    /**
     * 多言語設定が有効か判定する。
     */
    private function isLanguageMultiOn(): bool
    {
        foreach (Configs::getSharedConfigs() as $config) {
            if ($config->name !== 'language_multi_on') {
                continue;
            }

            return $config->value == '1';
        }

        return false;
    }
}
