<?php
// The Monday containing the selected date is the first column on the board.
function scheduleWeek(DateTimeImmutable $selected): DateTimeImmutable
{
    return $selected->modify('monday this week');
}

function venueStatus(array $slot): string
{
    if ($slot['mine'] === 'pending') return 'Your request is pending';
    if ($slot['mine'] === 'cancellation_requested') return 'Your cancellation is pending';
    if ($slot['mine']) return 'Reserved by your group';
    if ($slot['booked'] === 'pending') return 'Awaiting confirmation';
    if ($slot['booked'] === 'cancellation_requested') return 'Cancellation pending';
    if ($slot['booked']) return 'Reserved';
    if (!$slot['active'] || $slot['closed']) return 'Closed';
    return 'Available';
}

function scheduleTone(array $slot): string
{
    if (!$slot['active'] || $slot['closed']) return 'closed';
    if ($slot['mine']) return 'booked';
    return $slot['booked'] ? 'full' : 'available';
}

function scheduleBoard(string $page, DateTimeImmutable $selected, array $slots, string $rows, string $controls = '', string $status = ''): string
{
    $week = scheduleWeek($selected);
    $date = $selected->format('Y-m-d');
    $heads = $days = $grid = '';
    $cells = [];
    foreach ($slots as $slot) {
        $hour = (int) substr($slot['start_time'], 0, 2);
        $cells[$hour][$slot['slot_date']][] = $slot;
    }
    for ($i = 0; $i < 7; $i++) {
        $day = $week->modify("+$i days");
        $values = ['date' => $day->format('Y-m-d'), 'dow' => $day->format('D'), 'day' => $day->format('j'),
            'full' => $day->format('l, F j, Y'), 'page' => $page,
            'selected' => $day->format('Y-m-d') === $date ? 'date' : 'false'];
        $days .= view('schedule_day', $values);
        $heads .= view('schedule_column', $values);
    }
    $hours = array_keys($cells);
    sort($hours);
    foreach ($hours ?: range(8, 13) as $hour) {
        $grid .= view('schedule_hour', ['time' => $selected->setTime($hour, 0)->format('g A')]);
        for ($i = 0; $i < 7; $i++) {
            $key = $week->modify("+$i days")->format('Y-m-d');
            $cards = '';
            foreach ($cells[$hour][$key] ?? [] as $slot) {
                $state = venueStatus($slot);
                $cards .= view('schedule_card', ['page' => $page, 'date' => $key, 'id' => $slot['id'],
                    'tone' => scheduleTone($slot), 'time' => date('g:i A', strtotime($slot['start_time'])), 'state' => $state]);
            }
            $grid .= view('schedule_cell', [], ['cards' => $cards]);
        }
    }
    return view('schedule', ['month' => $selected->format('F Y'), 'date_label' => $selected->format('D, M j'),
        'week_label' => $week->format('M j') . ' – ' . $week->modify('+6 days')->format('M j'),
        'previous' => $selected->modify('-7 days')->format('Y-m-d'), 'next' => $selected->modify('+7 days')->format('Y-m-d'),
        'page' => $page, 'status' => $status, 'empty' => $rows ? '' : 'No slots scheduled for this day.',
        'mode' => 'Gymnasium schedule'],
        compact('heads', 'days', 'grid', 'rows', 'controls'));
}
