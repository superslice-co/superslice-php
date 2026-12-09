<?php

declare(strict_types=1);

namespace Superslice;

/**
 * PHPDoc array shapes for the API's objects. Responses are plain associative
 * arrays; these aliases are for your IDE and static analysis. Fields the API
 * adds later arrive in the arrays untouched. Money is always an integer in the
 * currency's minor unit (`total_minor`, `amount_minor`).
 *
 * @phpstan-type SlicerName 'bambu-studio'|'creality-print'|'elegoo-slicer'|'orca-slicer'|'prusa-slicer'
 * @phpstan-type PresetRef string|array{preset_id: string}
 * @phpstan-type PriceLine array{name: string, basis: 'gram'|'hour'|'order'|'percent', amount: string, amount_minor: int}
 * @phpstan-type Price array{currency: string, total_minor: int, lines: list<PriceLine>, minimum_adjustment_minor: int}
 * @phpstan-type SliceResult array{print_time_s: int, model_time_s: int|null, silent_time_s: int|null, filament_g: int|float, filament_mm: int|float, support: array{enabled: bool, type: string|null, build_plate_only: bool|null, filament_g: int|float|null, print_time_s: int|float|null}, plates: list<array{index: int, print_time_s: int|float, model_time_s: int|float|null, silent_time_s: int|float|null, filament_g: int|float, filament_mm: int|float, support_filament_g: int|float|null}>, applied: array<string, string>}
 * @phpstan-type Slice array{id: string, status: 'awaiting_model'|'queued'|'processing'|'succeeded'|'failed', model: array{id: string, filename: string, bytes: int|null}, engine: array{release: string, slicer: SlicerName, version: string, profiles: string}, preset: array{printer: string, process: string, filament: string, plate: string|null}, overrides: array<string, string>, scale: int|float|null, orient: bool, result: SliceResult|null, error: array{code: string, message: string}|null, price: Price|null, settings_source: 'preset'|'model'|null, paired_slice: array{id: string}|null, metadata: array<string, mixed>|null, created_at: string, finished_at: string|null}
 * @phpstan-type SliceCreateParams array{file?: string|resource|array{contents: string, filename?: string}, model?: array{id: string}|array{source_url: string, filename?: string}, slicer: SlicerName, printer: PresetRef, process: PresetRef, filament: PresetRef, engine_release?: string, plate_type?: string, scale?: int|float, orient?: bool, model_settings?: 'preset'|'model'|'both', supports?: array{enabled?: bool, type?: string, build_plate_only?: bool}, overrides?: array<string, string>, callback_url?: string, metadata?: array<string, mixed>}
 * @phpstan-type Model array{id: string, status: 'fetching'|'uploaded'|'failed'|'deleted', filename: string, format: 'stl'|'3mf', bytes: int|null, sha256: string|null, source_url: string|null, error: array{code: string, message: string|null}|null, created_at: string, expires_at: string|null}
 * @phpstan-type Engine array{id: string, slicer: SlicerName, version: string, profiles: string, status: 'active'|'deprecated'|'retired', supports: array{types: list<string>}, released_at: string|null, app_released_at: string|null, retires_at: string|null, notes: string|null}
 * @phpstan-type EngineList array{data: list<Engine>}
 * @phpstan-type Preset array{id: string, slicer: SlicerName, kind: 'machine'|'process'|'filament', name: string, base: string, settings: array<string, string|list<string>>, status: 'validating'|'ready'|'failed', releases: list<array{engine_release: string, status: 'validating'|'ready'|'failed', error: array{code: string, message: string}|null, validated_at: string|null}>, used_in_pricing: list<string>, created_at: string}
 * @phpstan-type Slicer array{slicer: SlicerName, mode: 'off'|'latest'|'pick', engine_releases: list<string>, default_engine_release: string|null, versions: list<array{app_version: string, presets: string, engine_release: string|null}>}
 * @phpstan-type PricingLine array{name: string, basis: 'gram'|'hour'|'order'|'percent', amount: string, variations?: list<array{kind: 'filament'|'machine'|'process'|'supports'|'setting'|'metadata', slicer?: SlicerName, amount: string, preset?: string, preset_id?: string|null, preset_status?: 'validating'|'ready'|'failed'|null, key?: string, value?: string}>}
 * @phpstan-type PricingRules array{enabled: bool, currency: string, minimum: string, lines: list<PricingLine>, updated_at: string}
 * @phpstan-type PutPricingRequest array{enabled?: bool, currency?: string, minimum?: string, lines?: list<array<string, mixed>>}
 * @phpstan-type WebhookEvent array{event: string, event_id: string, data: array<string, mixed>}
 */
final class Types
{
    private function __construct()
    {
    }
}
