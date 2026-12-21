<?php
declare(strict_types=1);

require_once __DIR__ . '/tracker.php';

try {
    $trackerState = recordPageView();
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('The page-view counter is temporarily unavailable.');
}

$pageViews = $trackerState['views'];
$configFile = dirname(__DIR__) . '/cams.php';
$videoUrl = '';
$videoError = '';

if (is_file($configFile)) {
    if (!is_readable($configFile)) {
        error_log('The LOCLIVE video configuration is not readable.');
        http_response_code(500);
        exit('The video configuration is temporarily unavailable.');
    }

    $config = require $configFile;

    if (!is_array($config) || !isset($config['video_url']) || !is_string($config['video_url'])) {
        error_log('The LOCLIVE video configuration must return a string video_url.');
        $videoError = 'Video configuration must return an array containing a string video_url.';
    } else {
        $candidate = trim($config['video_url']);
        $urlParts = parse_url($candidate);

        if (
            filter_var($candidate, FILTER_VALIDATE_URL) === false ||
            !is_array($urlParts) ||
            !isset($urlParts['scheme'], $urlParts['host']) ||
            strtolower($urlParts['scheme']) !== 'https' ||
            $urlParts['host'] === '' ||
            isset($urlParts['user']) ||
            isset($urlParts['pass'])
        ) {
            error_log('The LOCLIVE video URL must be a valid HTTPS URL without embedded credentials.');
            $videoError = 'The configured video URL must be a valid HTTPS URL.';
        } else {
            $videoUrl = $candidate;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LOCLIVE - Video Player</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 20px;
            background: #050505;
            color: #00ff99;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
        }
        .container {
            width: 100%;
            max-width: 900px;
        }
        .header {
            margin-bottom: 20px;
            text-align: center;
        }
        .header h1 {
            font-size: 25px;
            letter-spacing: 4px;
        }
        .header p {
            color: #888;
            font-size: 13px;
        }
        .video-container {
            width: 100%;
            aspect-ratio: 16 / 9;
            overflow: hidden;
            border: 1px solid #00ff99;
            border-radius: 10px;
            background: #111;
        }
        iframe {
            width: 100%;
            height: 100%;
            border: 0;
        }
        .message {
            padding: 50px 15px;
            color: #aaa;
            text-align: center;
        }
        .footer {
            margin-top: 18px;
            color: #666;
            font-size: 12px;
            text-align: center;
        }
    </style>
</head>
<body>
    <main class="container">
        <header class="header">
            <h1>LOCLIVE</h1>
            <p>Live Video Player</p>
        </header>

        <section class="video-container" aria-label="Video player">
            <?php if ($videoUrl !== ''): ?>
                <iframe
                    src="<?= htmlspecialchars($videoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                    title="LOCLIVE Video Player"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                    allowfullscreen>
                </iframe>
            <?php else: ?>
                <div class="message">
                    <h2><?= $videoError === '' ? 'No Video Configured' : 'Video Configuration Error' ?></h2>
                    <p>
                        <?= htmlspecialchars(
                            $videoError !== '' ? $videoError : 'Configure video_url in the project-root cams.php file.',
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        ) ?>
                    </p>
                </div>
            <?php endif; ?>
        </section>

        <footer class="footer">
            LOCLIVE | Anonymous page views: <?= htmlspecialchars((string) $pageViews, ENT_QUOTES, 'UTF-8') ?>.
            Location data is saved only when submitted to the authenticated live dashboard.
        </footer>
    </main>
</body>
</html>
