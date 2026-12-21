<?php
function trackerStatePath()
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'page-tracker-' . hash('sha256', dirname(__DIR__)) . '.json';
}

function openTrackerState($lockType)
{
    $handle = fopen(trackerStatePath(), 'c+');
    if ($handle === false) {
        throw new RuntimeException('Unable to open the page tracker state.');
    }

    if (!flock($handle, $lockType)) {
        fclose($handle);
        throw new RuntimeException('Unable to lock the page tracker state.');
    }

    return $handle;
}

function readTrackerState($handle)
{
    rewind($handle);
    $contents = stream_get_contents($handle);
    if ($contents === false) {
        throw new RuntimeException('Unable to read the page tracker state.');
    }

    if ($contents === '') {
        return array('views' => 0, 'events' => array());
    }

    $state = json_decode($contents, true);
    if (
        json_last_error() !== JSON_ERROR_NONE ||
        !is_array($state) ||
        !isset($state['views'], $state['events']) ||
        !is_int($state['views']) ||
        $state['views'] < 0 ||
        !is_array($state['events'])
    ) {
        throw new RuntimeException('The page tracker state is invalid.');
    }

    foreach ($state['events'] as $event) {
        if (!is_string($event)) {
            throw new RuntimeException('The page tracker event data is invalid.');
        }
    }

    return $state;
}

function recordPageView()
{
    $handle = openTrackerState(LOCK_EX);

    try {
        $state = readTrackerState($handle);
        $state['views']++;
        $state['events'][] = gmdate('c');
        $state['events'] = array_slice($state['events'], -100);

        $contents = json_encode($state);
        if ($contents === false) {
            throw new RuntimeException('Unable to encode the page tracker state.');
        }

        rewind($handle);
        if (!ftruncate($handle, 0)) {
            throw new RuntimeException('Unable to clear the page tracker state.');
        }

        $length = strlen($contents);
        $written = 0;
        while ($written < $length) {
            $bytes = fwrite($handle, substr($contents, $written));
            if ($bytes === false || $bytes === 0) {
                throw new RuntimeException('Unable to write the page tracker state.');
            }
            $written += $bytes;
        }

        if (!fflush($handle)) {
            throw new RuntimeException('Unable to flush the page tracker state.');
        }

        return $state;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function getTrackerState()
{
    $handle = openTrackerState(LOCK_SH);

    try {
        return readTrackerState($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function requireTrackerAuthentication()
{
    $expectedPassword = getenv('PAGE_TRACKER_PASSWORD');
    $providedPassword = isset($_SERVER['PHP_AUTH_PW']) ? $_SERVER['PHP_AUTH_PW'] : '';
    $providedUser = isset($_SERVER['PHP_AUTH_USER']) ? $_SERVER['PHP_AUTH_USER'] : '';

    if ($expectedPassword === false || $expectedPassword === '') {
        http_response_code(503);
        exit('Set PAGE_TRACKER_PASSWORD to enable the private live dashboard.');
    }

    if ($providedUser !== 'owner' || !hash_equals($expectedPassword, $providedPassword)) {
        header('WWW-Authenticate: Basic realm="Private page tracker"');
        http_response_code(401);
        exit('Authentication required.');
    }
}
