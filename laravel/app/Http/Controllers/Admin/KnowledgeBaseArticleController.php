<?php

namespace App\Http\Controllers\Admin;

use App\Application\KnowledgeBase\DeleteKnowledgeBaseArticle;
use App\Application\KnowledgeBase\ManageKnowledgeBaseArticle;
use App\Application\KnowledgeBase\OrganizeKnowledgeBase;
use App\Application\KnowledgeBase\RecordKnowledgeBaseFeedback;
use App\Application\KnowledgeBase\TrackKnowledgeBaseView;
use App\Application\ReferenceData\MutationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManageKnowledgeBaseArticleRequest;
use App\Http\Requests\KnowledgeBaseVoteRequest;
use App\Infrastructure\Legacy\LegacyHtmlPurifier;
use App\Models\KnowledgeBaseArticle;
use App\Models\KnowledgeBaseGroup;
use App\Models\Staff;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class KnowledgeBaseArticleController extends Controller
{
    public function index(Request $request): View
    {
        $query = KnowledgeBaseArticle::query()->with('group')->withCount(['views', 'feedback'])
            ->orderBy('articlegroup')->orderBy('article_order')->orderBy('articleid');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($query) use ($search): void {
                $query->where('subject', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%');
            });
        }
        if ($request->filled('groupid')) {
            $query->where('articlegroup', (int) $request->query('groupid'));
        }

        return view('admin.knowledge-base.articles', [
            'articles' => $query->paginate(25)->withQueryString(),
            'groups' => KnowledgeBaseGroup::query()->orderBy('group_order')->get(),
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    public function create(): View
    {
        return $this->form();
    }

    public function store(ManageKnowledgeBaseArticleRequest $request, ManageKnowledgeBaseArticle $manage): RedirectResponse
    {
        /** @var Staff $staff */ $staff = $request->user('staff');
        [, $article] = $manage->handle($request->validated(), $staff);

        return to_route('staff.knowledge-base.articles.edit', $article)->with('status', 'Knowledge-base article added.');
    }

    public function edit(KnowledgeBaseArticle $knowledgeBaseArticle): View
    {
        return $this->form($knowledgeBaseArticle);
    }

    public function update(ManageKnowledgeBaseArticleRequest $request, ManageKnowledgeBaseArticle $manage, KnowledgeBaseArticle $knowledgeBaseArticle): RedirectResponse
    {
        /** @var Staff $staff */ $staff = $request->user('staff');
        [$result] = $manage->handle($request->validated(), $staff, $knowledgeBaseArticle);

        return to_route('staff.knowledge-base.articles.edit', $knowledgeBaseArticle)->with(
            'status',
            $result === MutationResult::Updated ? 'Knowledge-base article updated.' : 'No changes were needed.',
        );
    }

    public function show(string $slug, Request $request, LegacyHtmlPurifier $purifier, TrackKnowledgeBaseView $tracker): View
    {
        $article = KnowledgeBaseArticle::query()->with('group')->where('slug', $slug)->firstOrFail();
        $tracker->handle($article, $request);

        return view('admin.knowledge-base.show', [
            'article' => $article,
            'articleHtml' => $purifier->purify($article->description),
            'relatedArticles' => $this->related($article, true),
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    public function destroy(Request $request, KnowledgeBaseArticle $knowledgeBaseArticle, DeleteKnowledgeBaseArticle $delete): RedirectResponse
    {
        /** @var Staff $staff */ $staff = $request->user('staff');
        $delete->handle($knowledgeBaseArticle, $staff);

        return to_route('staff.knowledge-base.articles.index')->with('status', 'Knowledge-base article deleted.');
    }

    public function status(Request $request, KnowledgeBaseArticle $knowledgeBaseArticle, OrganizeKnowledgeBase $organize): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'boolean']]);
        /** @var Staff $staff */ $staff = $request->user('staff');
        $organize->setArticleStatus($knowledgeBaseArticle, (bool) $data['status'], $staff);

        return response()->json(['success' => true]);
    }

    public function reorder(Request $request, OrganizeKnowledgeBase $organize): JsonResponse
    {
        $data = $request->validate([
            'groupid' => ['required', 'integer'],
            'order' => ['required', 'array'],
            'order.*' => ['required', 'array', 'size:2'],
            'order.*.0' => ['required', 'integer'],
            'order.*.1' => ['required', 'integer', 'min:0'],
        ]);

        $success = $organize->reorderArticles($data['order'], (int) $data['groupid']);

        return response()->json(['success' => $success, 'message' => $success ? 'Knowledge-base article updated.' : '']);
    }

    public function vote(KnowledgeBaseVoteRequest $request, RecordKnowledgeBaseFeedback $feedback): JsonResponse
    {
        $article = KnowledgeBaseArticle::query()->findOrFail((int) $request->validated('articleid'));

        return response()->json($feedback->handle($article, (bool) $request->validated('answer'), $request->ip()));
    }

    public function json(KnowledgeBaseArticle $knowledgeBaseArticle): JsonResponse
    {
        return response()->json($knowledgeBaseArticle->only([
            'articleid', 'articlegroup', 'subject', 'description', 'slug', 'active', 'datecreated', 'article_order', 'staff_article',
        ]));
    }

    private function form(?KnowledgeBaseArticle $article = null): View
    {
        return view('admin.knowledge-base.form', [
            'article' => $article,
            'groups' => KnowledgeBaseGroup::query()->orderBy('group_order')->get(),
            'viewCount' => $article?->views()->count() ?? 0,
            'writesEnabled' => (bool) config('legacy.database.writes_enabled') && ! config('legacy.database.read_only'),
        ]);
    }

    private function related(KnowledgeBaseArticle $article, bool $staffOnly): mixed
    {
        return KnowledgeBaseArticle::query()
            ->where('articlegroup', $article->articlegroup)
            ->whereKeyNot($article->getKey())
            ->where('active', true)
            ->where('staff_article', $staffOnly)
            ->orderBy('article_order')
            ->limit(5)
            ->get();
    }
}
