<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MediaCreative Laravel Modernization</title>
    @fonts
    <style>
        :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f4f7fb; color: #152238; font-size: 14px; line-height: 1.55; }
        main { width: min(920px, calc(100% - 32px)); margin: 0 auto; padding: 72px 0; }
        .eyebrow { color: #2563eb; font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
        h1 { max-width: 720px; margin: 12px 0 16px; font-family: 'Inter Tight', Inter, sans-serif; font-size: clamp(28px, 4vw, 36px); line-height: 1.2; letter-spacing: -.028em; }
        .lead { max-width: 680px; margin: 0; color: #53627a; font-size: 16px; line-height: 1.6; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 42px; }
        .card { padding: 22px; border: 1px solid #dce4ef; border-radius: 16px; background: #fff; box-shadow: 0 14px 40px rgba(15, 23, 42, .06); }
        .label { color: #718096; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .value { margin-top: 8px; font-size: 20px; font-weight: 750; }
        .status { display: inline-flex; align-items: center; gap: 8px; }
        .status::before { width: 9px; height: 9px; border-radius: 50%; background: #16a34a; content: ''; box-shadow: 0 0 0 4px #dcfce7; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 30px; }
        a { display: inline-flex; min-height: 44px; align-items: center; padding: 0 18px; border-radius: 10px; color: #fff; background: #1d4ed8; font-weight: 700; text-decoration: none; }
        a.secondary { border: 1px solid #cad5e5; color: #26364e; background: #fff; }
        .note { margin-top: 32px; padding: 16px 18px; border-left: 4px solid #f59e0b; border-radius: 8px; background: #fffbeb; color: #7c4a03; line-height: 1.6; }
        @media (max-width: 720px) { main { padding: 44px 0; } .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main>
    <div class="eyebrow">Laravel workspace</div>
    <h1>MediaCreative is running on Laravel locally.</h1>
    <p class="lead">Sign in to use the migrated authentication, customer directory, knowledge base, announcements, and setup modules. The remaining business workflows are still being migrated.</p>

    <section class="grid" aria-label="Runtime status">
        <article class="card">
            <div class="label">New runtime</div>
            <div class="value status">Laravel {{ app()->version() }}</div>
        </article>
        <article class="card">
            <div class="label">Current phase</div>
            <div class="value">Incremental migration</div>
        </article>
        <article class="card">
            <div class="label">Original database</div>
            <div class="value">Preserved</div>
        </article>
    </section>

    <div class="actions">
        <a href="{{ route('staff.dashboard') }}">Open Laravel administration</a>
        <a href="{{ route('client.dashboard') }}">Open Laravel customer portal</a>
        <a href="{{ route('migration.status') }}">View runtime status</a>
        <a class="secondary" href="{{ config('legacy.url') }}">Open legacy application</a>
    </div>

    <div class="note">Laravel uses the dedicated <strong>mediacreative_laravel</strong> database. The original <strong>mediacre_account</strong> database is preserved. Full production cutover is pending the remaining workflows and production mail configuration.</div>
</main>
</body>
</html>
