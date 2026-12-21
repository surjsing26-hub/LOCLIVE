<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tracker.php';

if (DIRECTORY_SEPARATOR === '\\' && function_exists('sapi_windows_vt100_support')) {
    sapi_windows_vt100_support(STDOUT, true);
}

function locliveColor($text, $color)
{
    return "\033[" . $color . 'm' . $text . "\033[0m";
}

function locliveBoxRow($left, $right, $leftColor, $rightColor)
{
    $width = 62;
    $padding = max(1, $width - strlen($left) - strlen($right));

    return '│ ' . locliveColor($left, $leftColor) . str_repeat(' ', $padding) .
        locliveColor($right, $rightColor) . " │\n";
}

function renderLocLiveBanner()
{
    $border = locliveColor('╭' . str_repeat('─', 64) . '╮', '38;5;45');
    $bottom = locliveColor('╰' . str_repeat('─', 64) . '╯', '38;5;45');

    echo $border . "\n";
    echo locliveBoxRow('[~]  LOCLIVE', 'LIVE', '1;38;5;45', '1;38;5;82');
    echo locliveBoxRow('ANONYMOUS PAGE ACTIVITY', 'AUTHORIZED LAB', '38;5;252', '38;5;45');
    echo $bottom . "\n\n";
}

function renderLocLiveDashboard($state)
{
    echo "\033[2J\033[H";
    renderLocLiveBanner();

    $events = array_slice(array_reverse($state['events']), 0, 10);
    echo locliveColor('  OVERVIEW', '1;38;5;45') . "\n";
    echo '  Total page loads     ' . locliveColor((string) $state['views'], '1;37') . "\n";
    echo '  Recent events        ' . count($events) . " / 10\n";
    echo '  Refreshed             ' . gmdate('Y-m-d H:i:s') . " UTC\n\n";

    echo locliveColor('  RECENT ACTIVITY', '1;38;5;45') . "\n";
    echo locliveColor('  ┌──────────────────────────────────────────────────────────────┐', '38;5;240') . "\n";
    if (count($events) === 0) {
        echo locliveColor('  │', '38;5;240') . '  No page loads recorded yet.' .
            str_repeat(' ', 33) . locliveColor('│', '38;5;240') . "\n";
    } else {
        foreach ($events as $event) {
            $row = '  ' . $event . '  PAGE LOAD';
            $row = substr($row, 0, 60);
            echo locliveColor('  │', '38;5;240') . ' ' . $row .
                str_repeat(' ', max(0, 61 - strlen($row))) . locliveColor('│', '38;5;240') . "\n";
        }
    }
    echo locliveColor('  └──────────────────────────────────────────────────────────────┘', '38;5;240') . "\n\n";

    echo locliveColor('  PRIVACY', '1;38;5;45') . "\n";
    echo "  Anonymous timestamps only; no identities or locations collected.\n";
    echo locliveColor('  Refreshes every 2 seconds  |  Ctrl+C to exit', '38;5;244') . "\n";
}

while (true) {
    try {
        renderLocLiveDashboard(getTrackerState());
    } catch (RuntimeException $exception) {
        echo "\033[2J\033[H";
        renderLocLiveBanner();
        echo 'Tracker unavailable: ' . $exception->getMessage() . "\n";
        echo "Retrying in 2 seconds. Press Ctrl+C to exit.\n";
    }

    sleep(2);
}
