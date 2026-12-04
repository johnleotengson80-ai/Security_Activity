<?php
// Values are escaped once. Only other rendered templates belong in $fragments.
function view(string $name, array $values = [], array $fragments = []): string
{
    $html = file_get_contents(dirname(__DIR__) . '/html/' . $name . '.html');
    return preg_replace_callback('/{{(\w+)}}/', function ($match) use ($values, $fragments) {
        $key = $match[1];
        return $fragments[$key] ?? esc((string) ($values[$key] ?? ''));
    }, $html);
}

function options(array $choices, string $selected = ''): string
{
    $html = '';
    foreach ($choices as $value => $label) {
        $html .= view('option', ['value' => $value, 'label' => $label,
            'selected' => (string) $value === $selected ? 'selected' : '']);
    }
    return $html;
}

function passwordRulesView(): string
{
    return view('password_rules', ['min' => PASSWORD_MIN, 'max' => PASSWORD_MAX]);
}
