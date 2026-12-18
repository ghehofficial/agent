<?php

namespace App\Agent\Samples;

use App\Models\SampleRecord;

// Base sample rows plus this visitor's own changes
class SampleStore
{
    public function __construct(private string $system, private string $visitor) {}

    /** @return list<array<string, mixed>> */
    public function all(string $collection): array
    {
        return SampleRecord::query()
            ->where('system', $this->system)->where('collection', $collection)
            ->where(fn ($q) => $q->whereNull('visitor')->orWhere('visitor', $this->visitor))
            ->orderBy('id')->pluck('data')->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function add(string $collection, array $data): array
    {
        $data = ['id' => SampleSystems::newId()] + $data;
        SampleRecord::query()->create([
            'system' => $this->system, 'collection' => $collection,
            'visitor' => $this->visitor, 'record_id' => $data['id'], 'data' => $data,
        ]);

        return $data;
    }
}
