<?php

namespace App\Agent\Samples;

use App\Agent\Tools\ToolResult;
use App\Models\SampleRecord;
use App\Models\System;
use App\Models\Tool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Built-in sample systems with believable data, so visitors can try real
 * multi-step work without connecting anything. Writes are kept per visitor
 * and wiped nightly.
 */
class SampleSystems
{
    public const SYSTEMS = [
        'clinic' => 'Sample clinic',
        'fleet' => 'Sample fleet',
        'shop' => 'Sample shop',
        'leads' => 'Sample lead inbox',
    ];

    /** @return array<string, list<array{name: string, description: string, rule: string, schema: array<string, mixed>}>> */
    public static function tools(): array
    {
        $o = fn (array $props, array $required = []) => [
            'type' => 'object',
            'properties' => (object) $props,
            'required' => $required,
            'additionalProperties' => false,
        ];
        $s = fn (string $d) => ['type' => 'string', 'description' => $d];
        $n = fn (string $d) => ['type' => 'number', 'description' => $d];

        return [
            'clinic' => [
                ['name' => 'search_patients', 'rule' => 'allow', 'description' => 'Find patients by name. Returns id, name, phone and last visit.', 'schema' => $o(['name' => $s('Full or partial name')], ['name'])],
                ['name' => 'list_services', 'rule' => 'allow', 'description' => 'List clinic services with duration and price.', 'schema' => $o([])],
                ['name' => 'list_slots', 'rule' => 'allow', 'description' => 'Free appointment times on a date.', 'schema' => $o(['date' => $s('Date as YYYY-MM-DD')], ['date'])],
                ['name' => 'create_appointment', 'rule' => 'ask', 'description' => 'Book an appointment for a patient.', 'schema' => $o(['patient_id' => $s('Patient id'), 'date' => $s('YYYY-MM-DD'), 'time' => $s('HH:MM, 24-hour'), 'service' => $s('Service name')], ['patient_id', 'date', 'time', 'service'])],
                ['name' => 'send_sms', 'rule' => 'ask', 'description' => 'Text a patient.', 'schema' => $o(['patient_id' => $s('Patient id'), 'message' => $s('Text to send')], ['patient_id', 'message'])],
                ['name' => 'record_payment', 'rule' => 'ask', 'description' => 'Record a payment from a patient.', 'schema' => $o(['patient_id' => $s('Patient id'), 'amount' => $n('Amount in PHP'), 'method' => $s('cash, card or gcash')], ['patient_id', 'amount', 'method'])],
            ],
            'fleet' => [
                ['name' => 'list_deliveries', 'rule' => 'allow', 'description' => 'Deliveries scheduled on a date, with assignment status.', 'schema' => $o(['date' => $s('YYYY-MM-DD')], ['date'])],
                ['name' => 'list_drivers', 'rule' => 'allow', 'description' => 'Drivers and whether they are available.', 'schema' => $o([])],
                ['name' => 'list_vehicles', 'rule' => 'allow', 'description' => 'Vehicles with registration and insurance expiry dates.', 'schema' => $o([])],
                ['name' => 'assign_delivery', 'rule' => 'ask', 'description' => 'Assign a delivery to a driver and vehicle.', 'schema' => $o(['delivery_id' => $s('Delivery id'), 'driver_id' => $s('Driver id'), 'vehicle_id' => $s('Vehicle id')], ['delivery_id', 'driver_id', 'vehicle_id'])],
            ],
            'shop' => [
                ['name' => 'find_order', 'rule' => 'allow', 'description' => 'Look up orders by order number (like 1001) or customer email.', 'schema' => $o(['order_number' => $s('Order number'), 'email' => $s('Customer email')])],
                ['name' => 'search_products', 'rule' => 'allow', 'description' => 'Search products with price and stock.', 'schema' => $o(['query' => $s('Search words')], ['query'])],
                ['name' => 'list_abandoned_carts', 'rule' => 'allow', 'description' => 'Carts left without checking out in the last 7 days.', 'schema' => $o([])],
                ['name' => 'send_followup', 'rule' => 'ask', 'description' => 'Send a follow-up message about an abandoned cart.', 'schema' => $o(['cart_id' => $s('Cart id'), 'message' => $s('Message text')], ['cart_id', 'message'])],
            ],
            'leads' => [
                ['name' => 'get_business_info', 'rule' => 'allow', 'description' => 'The business FAQ: products, prices, delivery, hours and booking link.', 'schema' => $o([])],
                ['name' => 'send_reply', 'rule' => 'ask', 'description' => 'Reply to the lead on WhatsApp.', 'schema' => $o(['text' => $s('Reply text'), 'kind' => ['type' => 'string', 'enum' => ['greeting', 'faq', 'link', 'price', 'refund', 'other'], 'description' => 'What kind of reply this is']], ['text', 'kind'])],
                ['name' => 'log_to_crm', 'rule' => 'allow', 'description' => 'Create or update the contact in the CRM with a note and pipeline stage.', 'schema' => $o(['name' => $s('Lead name'), 'phone' => $s('Phone'), 'summary' => $s('One-line summary'), 'stage' => $s('Pipeline stage, like New leads')], ['name', 'summary'])],
                ['name' => 'add_sheet_row', 'rule' => 'allow', 'description' => 'Add the lead as a row in the leads spreadsheet.', 'schema' => $o(['name' => $s('Name'), 'phone' => $s('Phone'), 'source' => $s('Where the lead came from'), 'summary' => $s('Summary'), 'rating' => $s('hot, warm or cold')], ['name', 'summary'])],
                ['name' => 'rate_lead', 'rule' => 'allow', 'description' => 'Rate the lead hot, warm or cold.', 'schema' => $o(['rating' => ['type' => 'string', 'enum' => ['hot', 'warm', 'cold']], 'reason' => $s('Why')], ['rating', 'reason'])],
                ['name' => 'hand_to_person', 'rule' => 'allow', 'description' => 'Hand the conversation to a person and stop replying.', 'schema' => $o(['reason' => $s('Why a person is needed')], ['reason'])],
            ],
        ];
    }

    // Create or refresh the sample systems and their tools
    public static function install(): void
    {
        foreach (self::tools() as $slug => $tools) {
            $system = System::query()->firstOrCreate(
                ['user_id' => null, 'kind' => 'sample', 'slug' => $slug],
                ['name' => self::SYSTEMS[$slug]],
            );
            foreach ($tools as $t) {
                Tool::query()->updateOrCreate(
                    ['system_id' => $system->id, 'name' => $t['name']],
                    ['description' => $t['description'], 'input_schema' => $t['schema'], 'rule' => $t['rule']],
                );
            }
        }
    }

    // Nightly: drop visitors' changes and re-date the base data
    public static function reset(): void
    {
        DB::transaction(function () {
            SampleRecord::query()->delete();
            $now = now();
            foreach (self::seed() as $system => $collections) {
                foreach ($collections as $collection => $rows) {
                    foreach ($rows as $row) {
                        SampleRecord::query()->insert([
                            'system' => $system, 'collection' => $collection, 'visitor' => null,
                            'record_id' => $row['id'], 'data' => json_encode($row),
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
            }
        });
    }

    /** @return array<string, array<string, list<array<string, mixed>>>> */
    public static function seed(): array
    {
        $d = fn (int $days) => today()->addDays($days)->toDateString();
        $friday = today()->next(Carbon::FRIDAY)->toDateString();

        return [
            'clinic' => [
                'patients' => [
                    ['id' => 'P-1', 'name' => 'Maria Santos', 'phone' => '+63 917 555 0142', 'last_visit' => $d(-120)],
                    ['id' => 'P-2', 'name' => 'Jose Reyes', 'phone' => '+63 917 555 0177', 'last_visit' => $d(-30)],
                    ['id' => 'P-3', 'name' => 'Ana Lim', 'phone' => '+63 917 555 0103', 'last_visit' => $d(-400)],
                    ['id' => 'P-4', 'name' => 'Mark Cruz', 'phone' => '+63 917 555 0191', 'last_visit' => null],
                ],
                'services' => [
                    ['id' => 'S-1', 'name' => 'Cleaning', 'minutes' => 45, 'price' => 1200],
                    ['id' => 'S-2', 'name' => 'Check-up', 'minutes' => 30, 'price' => 800],
                    ['id' => 'S-3', 'name' => 'Filling', 'minutes' => 60, 'price' => 2500],
                ],
                'appointments' => [
                    ['id' => 'A-1', 'patient_id' => 'P-2', 'date' => $friday, 'time' => '09:00', 'service' => 'Check-up'],
                    ['id' => 'A-2', 'patient_id' => 'P-3', 'date' => $friday, 'time' => '14:00', 'service' => 'Filling'],
                ],
            ],
            'fleet' => [
                'deliveries' => [
                    ['id' => 'D-101', 'date' => $d(1), 'from' => 'Cebu City warehouse', 'to' => 'Mandaue, 12 A. Soriano Ave', 'load' => '3 boxes', 'driver_id' => null, 'vehicle_id' => null],
                    ['id' => 'D-102', 'date' => $d(1), 'from' => 'Cebu City warehouse', 'to' => 'Lapu-Lapu, Marina Mall', 'load' => '1 pallet', 'driver_id' => null, 'vehicle_id' => null],
                    ['id' => 'D-103', 'date' => $d(1), 'from' => 'Mandaue hub', 'to' => 'Talisay, 8 Tabunok Rd', 'load' => '6 boxes', 'driver_id' => null, 'vehicle_id' => null],
                ],
                'drivers' => [
                    ['id' => 'R-1', 'name' => 'Rico Bautista', 'available' => true],
                    ['id' => 'R-2', 'name' => 'Ben Tan', 'available' => true],
                    ['id' => 'R-3', 'name' => 'Lito Garcia', 'available' => false, 'note' => 'On leave'],
                ],
                'vehicles' => [
                    ['id' => 'V-1', 'type' => 'Van', 'plate' => 'GAB 1234', 'registration_expires' => $d(200), 'insurance_expires' => $d(150)],
                    ['id' => 'V-2', 'type' => 'Truck', 'plate' => 'NBC 5678', 'registration_expires' => $d(-5), 'insurance_expires' => $d(90)],
                    ['id' => 'V-3', 'type' => 'Motorcycle', 'plate' => '123 ABC', 'registration_expires' => $d(300), 'insurance_expires' => $d(10)],
                ],
            ],
            'shop' => [
                'orders' => [
                    ['id' => '1001', 'customer' => 'Ana Cruz', 'email' => 'ana@example.com', 'status' => 'Shipped', 'items' => '2 x Coffee beans 1kg', 'total' => 1700, 'tracking' => 'LBC 7788 1201', 'placed' => $d(-3)],
                    ['id' => '1002', 'customer' => 'Mark Lim', 'email' => 'mark@example.com', 'status' => 'Processing', 'items' => '1 x Hand grinder', 'total' => 2450, 'tracking' => null, 'placed' => $d(-1)],
                    ['id' => '1003', 'customer' => 'Ana Cruz', 'email' => 'ana@example.com', 'status' => 'Delivered', 'items' => '1 x Mug', 'total' => 350, 'tracking' => 'LBC 7788 0911', 'placed' => $d(-20)],
                ],
                'products' => [
                    ['id' => 'PR-1', 'name' => 'Coffee beans 1kg', 'price' => 850, 'stock' => 12],
                    ['id' => 'PR-2', 'name' => 'Ceramic mug', 'price' => 350, 'stock' => 0],
                    ['id' => 'PR-3', 'name' => 'Hand grinder', 'price' => 2450, 'stock' => 3],
                ],
                'carts' => [
                    ['id' => 'C-1', 'customer' => 'Bea Santos', 'email' => 'bea@example.com', 'items' => '1 x Hand grinder', 'total' => 2450, 'left' => $d(-1)],
                    ['id' => 'C-2', 'customer' => 'Paolo Diaz', 'email' => 'paolo@example.com', 'items' => '3 x Coffee beans 1kg', 'total' => 2550, 'left' => $d(-2)],
                ],
            ],
            'leads' => [
                'info' => [
                    ['id' => 'I-1', 'text' => "Acme Boxes sells and delivers moving boxes in Metro Cebu.\nPrices: 3 boxes PHP 1,350; 10 boxes PHP 4,000; tape PHP 90.\nDelivery: PHP 150, 2-3 days, Metro Cebu only.\nHours: Monday to Saturday, 8:00 to 18:00.\nBook or order: https://acme.example/order\nRefunds and complaints go to a person."],
                ],
            ],
        ];
    }

    /** @param  array<string, mixed>  $in */
    public function execute(string $system, string $tool, array $in, string $visitor): ToolResult
    {
        $store = new SampleStore($system, $visitor);
        $q = fn (string $k) => trim((string) ($in[$k] ?? ''));

        return match ("$system.$tool") {
            'clinic.search_patients' => ToolResult::json(array_values(array_filter(
                $store->all('patients'),
                fn ($p) => $q('name') !== '' && str_contains(mb_strtolower($p['name']), mb_strtolower($q('name'))),
            ))),
            'clinic.list_services' => ToolResult::json($store->all('services')),
            'clinic.list_slots' => $this->slots($store, $q('date')),
            'clinic.create_appointment' => $this->book($store, $in),
            'clinic.send_sms' => $this->recordOut($store, 'texts', $in, 'Text queued (sample, nothing is really sent).'),
            'clinic.record_payment' => $this->recordOut($store, 'payments', $in, 'Payment recorded.'),
            'fleet.list_deliveries' => ToolResult::json(array_values(array_filter($store->all('deliveries'), fn ($d) => $d['date'] === $q('date')))),
            'fleet.list_drivers' => ToolResult::json($store->all('drivers')),
            'fleet.list_vehicles' => ToolResult::json(array_map(fn ($v) => $v + ['today' => today()->toDateString()], $store->all('vehicles'))),
            'fleet.assign_delivery' => $this->assign($store, $in),
            'shop.find_order' => ToolResult::json(array_values(array_filter(
                $store->all('orders'),
                fn ($o) => ($q('order_number') !== '' && $o['id'] === ltrim($q('order_number'), '#'))
                    || ($q('email') !== '' && strcasecmp($o['email'], $q('email')) === 0),
            ))),
            'shop.search_products' => ToolResult::json(array_values(array_filter(
                $store->all('products'),
                fn ($p) => collect(explode(' ', mb_strtolower($q('query'))))->filter()->contains(fn ($w) => str_contains(mb_strtolower($p['name']), $w)),
            ))),
            'shop.list_abandoned_carts' => ToolResult::json($store->all('carts')),
            'shop.send_followup' => $this->recordOut($store, 'followups', $in, 'Follow-up queued (sample, nothing is really sent).'),
            'leads.get_business_info' => ToolResult::text($store->all('info')[0]['text'] ?? ''),
            'leads.send_reply' => $this->recordOut($store, 'replies', $in, 'Reply sent to the lead on WhatsApp (sample).'),
            'leads.log_to_crm' => $this->recordOut($store, 'crm', $in, 'Contact saved in the CRM with a note (sample).'),
            'leads.add_sheet_row' => $this->recordOut($store, 'sheet', $in, 'Row added to the leads sheet (sample).'),
            'leads.rate_lead' => $this->recordOut($store, 'ratings', $in, 'Lead rated '.$q('rating').'.'),
            'leads.hand_to_person' => $this->recordOut($store, 'handoffs', $in, 'Handed to a person. Stop replying to this lead.'),
            default => ToolResult::error('Unknown sample tool.'),
        };
    }

    private function slots(SampleStore $store, string $date): ToolResult
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ToolResult::error('Give the date as YYYY-MM-DD.');
        }
        $day = Carbon::parse($date);
        if ($day->isSunday()) {
            return ToolResult::json(['date' => $date, 'free' => [], 'note' => 'Closed on Sundays']);
        }
        $taken = collect($store->all('appointments'))->where('date', $date)->pluck('time')->all();
        $free = array_values(array_diff(['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'], $taken));

        return ToolResult::json(['date' => $date, 'free' => $free]);
    }

    /** @param  array<string, mixed>  $in */
    private function book(SampleStore $store, array $in): ToolResult
    {
        $patient = collect($store->all('patients'))->firstWhere('id', $in['patient_id'] ?? null);
        if (! $patient) {
            return ToolResult::error('No patient with that id.');
        }
        $clash = collect($store->all('appointments'))->first(fn ($a) => $a['date'] === ($in['date'] ?? '') && $a['time'] === ($in['time'] ?? ''));
        if ($clash) {
            return ToolResult::error('That time is already booked.');
        }
        $row = $store->add('appointments', ['patient_id' => $patient['id'], 'date' => $in['date'], 'time' => $in['time'], 'service' => $in['service']]);

        return ToolResult::json(['booked' => $row, 'patient' => $patient['name']]);
    }

    /** @param  array<string, mixed>  $in */
    private function assign(SampleStore $store, array $in): ToolResult
    {
        $vehicle = collect($store->all('vehicles'))->firstWhere('id', $in['vehicle_id'] ?? null);
        $driver = collect($store->all('drivers'))->firstWhere('id', $in['driver_id'] ?? null);
        if (! $vehicle || ! $driver) {
            return ToolResult::error('Unknown driver or vehicle.');
        }
        if (! $driver['available']) {
            return ToolResult::error("{$driver['name']} is not available.");
        }
        if ($vehicle['registration_expires'] < today()->toDateString()) {
            return ToolResult::error("{$vehicle['plate']} has an expired registration and can't be assigned.");
        }
        $store->add('assignments', $in);

        return ToolResult::text("Assigned {$in['delivery_id']} to {$driver['name']} in {$vehicle['plate']}.");
    }

    /** @param  array<string, mixed>  $in */
    private function recordOut(SampleStore $store, string $collection, array $in, string $message): ToolResult
    {
        $store->add($collection, $in);

        return ToolResult::text($message);
    }

    public static function newId(): string
    {
        return strtoupper(Str::random(6));
    }
}
