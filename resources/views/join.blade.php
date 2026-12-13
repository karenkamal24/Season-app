<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Season — دعوة للانضمام إلى مجموعة</title>
    <style>
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background: #f4f7fa;
            color: #092C4C;
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(9, 44, 76, 0.1);
            max-width: 420px;
            width: 100%;
            padding: 28px 24px;
            text-align: center;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 22px;
        }
        p {
            margin: 0 0 18px;
            color: #4a6075;
            font-size: 14px;
            line-height: 1.5;
        }
        .code-box {
            background: #eef4fa;
            border: 2px dashed #568FC1;
            border-radius: 12px;
            padding: 16px;
            margin: 18px 0;
            font-size: 28px;
            font-weight: 700;
            letter-spacing: 2px;
            direction: ltr;
            user-select: all;
            word-break: break-all;
        }
        .btn {
            display: block;
            text-decoration: none;
            border-radius: 10px;
            padding: 13px 16px;
            font-weight: 600;
            font-size: 15px;
            margin-top: 10px;
        }
        .btn-primary {
            background: #092C4C;
            color: #ffffff;
        }
        .stores {
            display: flex;
            gap: 10px;
            margin-top: 14px;
        }
        .stores a {
            flex: 1;
            background: #eef4fa;
            color: #092C4C;
            border: 1px solid #c2d7e8;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <main class="card">
        <h1>الانضمام إلى مجموعة Season</h1>
        <p>Join a Season group — انسخ الكود أو افتح التطبيق مباشرة</p>

        <div class="code-box">{{ $code }}</div>

        <a id="open-app-link" class="btn btn-primary" href="{{ $inviteUrl }}">
            فتح في تطبيق Season / Open in Season App
        </a>

        <div class="stores">
            <a class="btn" href="{{ $playStoreUrl !== '' ? $playStoreUrl : '#play-store' }}" rel="noopener noreferrer">
                Google Play
            </a>
            <a class="btn" href="{{ $appStoreUrl !== '' ? $appStoreUrl : '#app-store' }}" rel="noopener noreferrer">
                App Store
            </a>
        </div>
    </main>

    <script>
        (function () {
            var inviteUrl = @json($inviteUrl);
            var key = 'season_join_attempt_' + @json($code);
            try {
                if (!sessionStorage.getItem(key)) {
                    sessionStorage.setItem(key, '1');
                    window.location.href = inviteUrl;
                }
            } catch (e) {
                // Ignore storage errors in restricted webviews.
            }
        })();
    </script>
</body>
</html>
