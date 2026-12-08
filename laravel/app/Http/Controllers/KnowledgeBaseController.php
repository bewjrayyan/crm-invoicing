<?php

namespace App\Http\Controllers;

use App\Application\KnowledgeBase\RecordKnowledgeBaseFeedback;
use App\Application\KnowledgeBase\TrackKnowledgeBaseView;
use App\Http\Requests\KnowledgeBaseVoteRequest;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use App\Models\LegacyOption;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class KnowledgeBaseController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request)) {
            return $redirect;
        }

        return $this->catalog();
    }

    public function search(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request)) {
            return $redirect;
        }

        $data = $request->validate(['q' => ['nullable', 'string', 'max:255']]);

        return $this->catalog(trim((string) ($data['q'] ?? '')));
    }

    public function category(Request $request, string $slug): View|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request)) {
            return $redirect;
        }

        $group = KnowledgeBaseGroup::query()->where('group_slug', $slug)->where('active', true)->firstOrFail();

        return $this->catalog(null, $group);
    }

    public function article(Request $request, string $slug, LegacyHtmlPurifier $purifier, TrackKnowledgeBaseView $tracker): View|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request)) {
            return $redirect;
        }

        $article = KnowledgeBaseArticle::query()->with('group')
            ->visibleToCustomers()->where('slug', $slug)->firstOrFail();
        $tracker->handle($article, $request);

        return view('knowledge-base.article', [
            'article' => $article,
            'articleHtml' => $purifier->purify($article->description),
            'relatedArticles' => KnowledgeBaseArticle::query()
                ->visibleToCustomers()->where('articlegroup', $article->articlegroup)
                ->whereKeyNot($article->getKey())->orderBy('article_order')->limit(5)->get(),
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    public function vote(KnowledgeBaseVoteRequest $request, RecordKnowledgeBaseFeedback $feedback): JsonResponse|RedirectResponse
    {
        if ($redirect = $this->accessRedirect($request)) {
            return $redirect;
        }

        $article = KnowledgeBaseArticle::query()->visibleToCustomers()->findOrFail((int) $request->validated('articleid'));

        return response()->json($feedback->handle($article, (bool) $request->validated('answer'), $request->ip()));
    }

    private function catalog(?string $search = null, ?KnowledgeBaseGroup $category = null): View
    {
        $groups = KnowledgeBaseGroup::query()->where('active', true)
            ->when($category, fn ($query) => $query->whereKey($category->getKey()))
            ->whereHas('articles', function ($query) use ($search): void {
                $query->visibleToCustomers()->when($search, function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('subject', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%');
                    });
                });
            })
            ->with(['articles' => function ($query) use ($search): void {
                $query->visibleToCustomers()->when($search, function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('subject', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%');
                    });
                })->orderBy('article_order');
            }])
            ->orderBy('group_order')->get();

        return view('knowledge-base.index', compact('groups', 'search', 'category'));
    }

    private function accessRedirect(Request $request): ?RedirectResponse
    {
        if ($request->user('staff')) {
            return null;
        }

        $enabled = LegacyOption::query()->where('name', 'use_knowledge_base')->value('value') === '1';
        abort_unless($enabled, 404);

        $public = LegacyOption::query()->where('name', 'knowledge_base_without_registration')->value('value') === '1';
        if ($request->user('client') || $public) {
            return null;
        }

        return redirect()->guest(route('client.login'));
    }
}
