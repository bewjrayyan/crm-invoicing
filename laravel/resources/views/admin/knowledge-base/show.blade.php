<x-admin-layout :title="$article->subject" :heading="$article->subject" :description="$article->staff_article ? 'Internal staff article' : 'Customer knowledge-base article'">
    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
        <article class="rounded-2xl border border-slate-800 bg-slate-900 p-6">
            <div class="prose prose-invert max-w-none [&_a]:text-blue-300 [&_img]:rounded-xl">{!! $articleHtml !!}</div>
            @if ($writesEnabled)<div class="mt-8 border-t border-slate-800 pt-5" data-kb-vote data-url="{{ route('staff.knowledge-base.articles.vote') }}" data-article="{{ $article->getKey() }}"><p class="font-semibold">Did you find this article useful?</p><div class="mt-3 flex gap-3"><button type="button" data-answer="1" class="min-h-11 rounded-lg bg-emerald-600 px-4 font-semibold">Yes</button><button type="button" data-answer="0" class="min-h-11 rounded-lg bg-red-600 px-4 font-semibold">No</button></div><p data-response class="mt-3 text-sm text-slate-300" role="status"></p></div>@endif
        </article>
        @if ($relatedArticles->isNotEmpty())<aside class="rounded-2xl border border-slate-800 bg-slate-900 p-5"><h2 class="font-semibold">Related internal articles</h2><div class="mt-4 grid gap-3">@foreach ($relatedArticles as $related)<a href="{{ route('staff.knowledge-base.articles.show', $related->slug) }}" class="rounded-xl border border-slate-800 p-3 hover:border-blue-500"><span class="font-medium text-white">{{ $related->subject }}</span><span class="mt-1 block text-xs text-slate-400">{{ Str::limit(strip_tags($related->description), 110) }}</span></a>@endforeach</div></aside>@endif
    </div>
</x-admin-layout>
