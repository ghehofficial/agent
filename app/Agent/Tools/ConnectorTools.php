<?php

namespace App\Agent\Tools;

use App\Agent\Connectors\Ghl;
use App\Agent\Connectors\Sheets;
use App\Agent\Connectors\Shopify;
use App\Agent\Connectors\WhatsApp;
use App\Models\Connector;

// Tools a run gets from the workspace's ready-made connectors
class ConnectorTools
{
    public const LABELS = ['whatsapp' => 'WhatsApp', 'ghl' => 'GoHighLevel', 'sheets' => 'Google Sheets', 'shopify' => 'Shopify'];

    public function __construct(private WhatsApp $wa, private Ghl $ghl, private Sheets $sheets, private Shopify $shopify) {}

    /** @return list<ToolDef> */
    public function for(Connector $c): array
    {
        $o = fn (array $props, array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $s = fn (string $d) => ['type' => 'string', 'description' => $d];
        $label = self::LABELS[$c->kind] ?? $c->kind;
        $def = fn (string $name, string $rule, string $desc, array $schema, \Closure $run) => new ToolDef(
            "{$c->kind}__{$name}", $name, $label, $rule, $desc, $schema,
            fn (array $in) => ToolResult::json($run($in)),
        );

        return match ($c->kind) {
            'whatsapp' => [
                $def('send_message', 'ask', 'Send a WhatsApp text. Works only within 24 hours of the customer\'s last message.', $o(['to' => $s('Phone number with country code'), 'text' => $s('Message')], ['to', 'text']),
                    fn ($in) => ['sent' => $this->wa->sendText($c, $in['to'], $in['text'])]),
            ],
            'ghl' => [
                $def('find_contacts', 'allow', 'Search CRM contacts by name, phone or email.', $o(['query' => $s('Search text')], ['query']),
                    fn ($in) => $this->ghl->findContacts($c, $in['query'])),
                $def('save_lead', 'ask', 'Create or update a contact, add a note, and open a deal if a pipeline is set.', $o(['name' => $s('Name'), 'phone' => $s('Phone'), 'email' => $s('Email'), 'note' => $s('Note')], ['name', 'note']),
                    function ($in) use ($c) {
                        $id = $this->ghl->upsertContact($c, $in);
                        $this->ghl->addNote($c, $id, $in['note']);
                        $this->ghl->openOpportunity($c, $id, $in['name']);

                        return ['contact_id' => $id];
                    }),
            ],
            'sheets' => [
                $def('read_rows', 'allow', 'Read the first rows of the leads sheet.', $o([]), fn () => $this->sheets->read($c)),
                $def('add_row', 'ask', 'Add a row to the sheet.', $o(['values' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Cell values in column order']], ['values']),
                    function ($in) use ($c) {
                        $this->sheets->append($c, array_values((array) $in['values']));

                        return ['added' => true];
                    }),
            ],
            'shopify' => [
                $def('find_orders', 'allow', 'Find orders. Query like "name:#1001" or "email:ana@example.com".', $o(['query' => $s('Shopify search query')], ['query']), fn ($in) => $this->shopify->orders($c, $in['query'])),
                $def('search_products', 'allow', 'Search products with price and stock.', $o(['query' => $s('Search words')], ['query']), fn ($in) => $this->shopify->products($c, $in['query'])),
                $def('find_customers', 'allow', 'Find customers by name, email or phone.', $o(['query' => $s('Search text')], ['query']), fn ($in) => $this->shopify->customers($c, $in['query'])),
                $def('abandoned_checkouts', 'allow', 'Recent checkouts left without paying.', $o([]), fn () => $this->shopify->abandonedCheckouts($c)),
                $def('create_customer', 'ask', 'Create a customer record.', $o(['first_name' => $s('First name'), 'last_name' => $s('Last name'), 'email' => $s('Email'), 'phone' => $s('Phone'), 'note' => $s('Note')], ['first_name']),
                    fn ($in) => ['customer_id' => $this->shopify->createCustomer($c, $in)]),
            ],
            default => [],
        };
    }
}
