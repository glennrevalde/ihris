<?php
/**
 * v38: Onboarding Checklist Templates: the tasks every new hire's checklist starts with (employment requirements,
 * contract, orientation, equipment, accounts), with the days from the start date they are due.
 */
crud_page([
    'page' => 'onboarding_templates', 'table' => 'onboarding_templates', 'title' => 'Onboarding Checklist Templates', 'singular' => 'task', 'module' => 'rec',
    'subtitle' => 'Tasks added to the checklist of a new hire when he is hired from an application or his onboarding is started.',
    'actions' => '<a class="btn" href="' . url('onboarding') . '">Onboarding</a>',
    'order' => "FIELD(category, 'requirements', 'contract', 'orientation', 'equipment', 'account', 'other'), sort_order, id",
    'fields' => [
        'title' => ['label' => 'Task', 'required' => true, 'wide' => true],
        'category' => ['label' => 'Category', 'type' => 'select', 'options' => ONB_CATEGORIES, 'required' => true],
        'due_days' => ['label' => 'Due (days from the start date)', 'type' => 'number', 'help' => '0 = on the first day; a negative number = before the start date.'],
        'description' => ['label' => 'Description', 'wide' => true],
        'needs_document' => ['label' => 'A file goes to the 201 file', 'type' => 'checkbox'],
        'employee_can_upload' => ['label' => 'The employee may upload it (My Onboarding)', 'type' => 'checkbox'],
        'sort_order' => ['label' => 'Order', 'type' => 'number'],
        'is_active' => ['label' => 'Active', 'type' => 'checkbox'],
    ],
    'defaults' => ['category' => 'requirements', 'due_days' => 0, 'is_active' => 1, 'sort_order' => 100],
    'list' => ['title', 'category', 'due_days', 'needs_document', 'employee_can_upload', 'is_active'],
    'format' => [
        'title' => fn($v, $r) => '<strong>' . h($v) . '</strong>' . ($r['description'] ? '<br><small class="muted">' . h($r['description']) . '</small>' : ''),
        'category' => fn($v) => h(ONB_CATEGORIES[$v] ?? $v),
        'due_days' => fn($v) => (int)$v === 0 ? 'First day' : ((int)$v > 0 ? 'Day ' . (int)$v : abs((int)$v) . ' day(s) before'),
        'needs_document' => fn($v) => $v ? 'Yes' : '',
        'employee_can_upload' => fn($v) => $v ? 'Yes' : '',
    ],
    'validate' => function ($d) {
        $e = [];
        if (isset($d['due_days']) && ((int)$d['due_days'] < -60 || (int)$d['due_days'] > 365)) {
            $e[] = 'Due: -60 to 365 days.';
        }
        return $e;
    },
]);
