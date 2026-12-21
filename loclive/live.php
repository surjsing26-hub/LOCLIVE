<?php
require_once __DIR__ . '/tracker.php';
requireTrackerAuthentication();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $readNumber = static function ($value, $minimum, $maximum) {
        if (!is_string($value) || trim($value) === '' || !is_numeric($value)) {
            return null;
        }

        $number = (float) $value;
        if (!is_finite($number) || $number < $minimum || $number > $maximum) {
            return null;
        }

        return $number;
    };

    $latitude = isset($_POST['lat']) ? $readNumber($_POST['lat'], -90, 90) : null;
    $longitude = isset($_POST['lon']) ? $readNumber($_POST['lon'], -180, 180) : null;
    $accuracy = isset($_POST['acc']) ? $readNumber($_POST['acc'], 0, PHP_FLOAT_MAX) : null;

    if ($latitude === null || $longitude === null || (isset($_POST['acc']) && $accuracy === null)) {
        http_response_code(400);
        echo json_encode(array('status' => 'error', 'message' => 'Location data is missing or invalid.'));
        exit;
    }

    $date = gmdate('dMYHis');
    $latitude = sprintf('%.15g', $latitude);
    $longitude = sprintf('%.15g', $longitude);
    $accuracy = $accuracy === null ? 'Unknown' : sprintf('%.15g', $accuracy);
    $data = "Latitude: " . $latitude . "\r\n" .
        "Longitude: " . $longitude . "\r\n" .
        "Accuracy: " . $accuracy . " meters\r\n" .
        "Google Maps: https://www.google.com/maps/place/" . $latitude . "," . $longitude . "\r\n" .
        "Date: " . $date . "\r\n";

    try {
        $storageDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR .
            'loclive-location-' . hash('sha256', __DIR__);
        $archiveDirectory = $storageDirectory . DIRECTORY_SEPARATOR . 'saved_locations';

        if (!is_dir($storageDirectory) && !@mkdir($storageDirectory, 0700, true) && !is_dir($storageDirectory)) {
            throw new RuntimeException('Unable to create the private location storage directory.');
        }
        if (!is_dir($archiveDirectory) && !@mkdir($archiveDirectory, 0700) && !is_dir($archiveDirectory)) {
            throw new RuntimeException('Unable to create the private location archive directory.');
        }
        if (!is_writable($storageDirectory) || !is_writable($archiveDirectory)) {
            throw new RuntimeException('The private location storage directory is not writable.');
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            if (!chmod($storageDirectory, 0700) || !chmod($archiveDirectory, 0700)) {
                throw new RuntimeException('Unable to restrict access to the location storage directories.');
            }
        }

        $file = 'location_' . $date . '_' . bin2hex(random_bytes(4)) . '.txt';
        $locationPath = $storageDirectory . DIRECTORY_SEPARATOR . $file;
        $archivePath = $archiveDirectory . DIRECTORY_SEPARATOR . $file;
        $currentPath = $storageDirectory . DIRECTORY_SEPARATOR . 'current_location.txt';
        $masterPath = $storageDirectory . DIRECTORY_SEPARATOR . 'saved.locations.txt';

        if (file_put_contents($locationPath, $data, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the timestamped location file.');
        }
        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($locationPath, 0600)) {
            throw new RuntimeException('Unable to restrict access to the timestamped location file.');
        }
        if (file_put_contents($currentPath, $data, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the current location file.');
        }
        if (file_put_contents($masterPath, "\n=== New Location Captured ===\n" . $data . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Unable to append to the location history file.');
        }
        if (!copy($locationPath, $archivePath)) {
            throw new RuntimeException('Unable to archive the timestamped location file.');
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            if (!chmod($currentPath, 0600) || !chmod($masterPath, 0600) || !chmod($archivePath, 0600)) {
                throw new RuntimeException('Unable to restrict access to the saved location files.');
            }
        }

        if (file_put_contents($storageDirectory . DIRECTORY_SEPARATOR . 'LocationLog.log', "Location captured\n", FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Unable to update the location marker file.');
        }

        echo json_encode(array('status' => 'success', 'message' => 'Location data received.'));
    } catch (Exception $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        echo json_encode(array('status' => 'error', 'message' => 'Could not save location data.'));
    }
    exit;
}

if (isset($_GET['events'])) {
    try {
        $state = getTrackerState();
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        http_response_code(500);
        exit('The live feed is temporarily unavailable.');
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($state);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LocLive | Live Page Visits</title>
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            max-width: 820px;
            margin: 0 auto;
            padding: 2rem 1rem;
            background: #f3f6fb;
            color: #222;
            font: 16px sans-serif;
        }
        .banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1.75rem 2rem;
            border-radius: 18px;
            background: linear-gradient(120deg, #10243a, #145b67);
            color: #fff;
            box-shadow: 0 12px 30px rgba(16, 36, 58, 0.18);
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .brand-logo {
            display: block;
            width: 3.75rem;
            height: 3.75rem;
            flex: 0 0 auto;
        }
        .banner-title {
            margin: 0;
            font-size: clamp(2rem, 6vw, 3rem);
            letter-spacing: -0.06em;
        }
        .banner-subtitle {
            margin: 0.5rem 0 0;
            color: #c9e6e8;
        }
        .banner-label {
            margin: 0 0 0.4rem;
            color: #82e1cb;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
        }
        .live-badge {
            flex: 0 0 auto;
            padding: 0.55rem 0.8rem;
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 999px;
            color: #fff;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.08em;
        }
        .live-badge::before {
            display: inline-block;
            width: 0.5rem;
            height: 0.5rem;
            margin-right: 0.45rem;
            border-radius: 50%;
            background: #62e2a8;
            content: "";
            vertical-align: 0.05rem;
        }
        .dashboard {
            margin-top: 1.25rem;
            padding: 1.5rem;
            border: 1px solid #e1e7ef;
            border-radius: 16px;
            background: #fff;
        }
        #status {
            color: #555;
        }
        #events {
            padding-left: 1.5rem;
        }
        #events li {
            margin: 0.6rem 0;
        }
        @media (max-width: 520px) {
            body {
                padding: 1rem 0.75rem;
            }
            .banner {
                align-items: flex-start;
                padding: 1.4rem;
            }
            .dashboard {
                padding: 1.1rem;
            }
        }
    </style>
</head>
<body>
    <header class="banner">
        <div class="brand">
            <img class="brand-logo" src="../lib/imgs/loclive-logo.svg" alt="" width="60" height="60">
            <div>
                <p class="banner-label">Anonymous live analytics</p>
                <h1 class="banner-title">LocLive</h1>
                <p class="banner-subtitle">A real-time view of page activity</p>
            </div>
        </div>
        <span class="live-badge">LIVE</span>
    </header>
    <main class="dashboard">
        <p>Total page loads: <strong id="view-count">Loading…</strong></p>
        <p id="status" role="status">Connecting…</p>
        <ol id="events"></ol>
    </main>
    <script>
        const statusElement = document.getElementById('status');
        const eventList = document.getElementById('events');
        const countElement = document.getElementById('view-count');

        async function refreshFeed() {
            try {
                const response = await fetch('live.php?events=1', {
                    cache: 'no-store',
                    credentials: 'same-origin'
                });
                if (!response.ok) {
                    throw new Error('Feed request failed.');
                }

                const data = await response.json();
                countElement.textContent = String(data.views);
                eventList.replaceChildren();

                data.events.slice().reverse().forEach(function (timestamp) {
                    const item = document.createElement('li');
                    item.textContent = new Date(timestamp).toLocaleString();
                    eventList.appendChild(item);
                });

                statusElement.textContent = 'Live — refreshes every two seconds. Times are approximate and anonymous.';
            } catch (error) {
                statusElement.textContent = 'Feed unavailable; retrying…';
            }
        }

        refreshFeed();
        window.setInterval(refreshFeed, 2000);
    </script>
</body>
</html>
