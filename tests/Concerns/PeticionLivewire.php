<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Petición de update de Livewire por la ruta real (livewire-<hash>/update), como la hace el navegador:
 * GET de la página → snapshot del HTML → POST JSON con X-Livewire. Livewire::test() NO pasa por esa
 * ruta ni por su middleware (web, persistente de la página, RequireLivewireHeaders): por eso no vio el 404.
 */
trait PeticionLivewire
{
    /** @return list<array{nombre: string, snapshot: string}> snapshots de la página, en orden. */
    protected function snapshotsDe(string $html): array
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $m);

        return array_map(function ($s) {
            $s = html_entity_decode($s, ENT_QUOTES);

            return ['nombre' => json_decode($s, true)['memo']['name'], 'snapshot' => $s];
        }, $m[1]);
    }

    protected function snapshotDe(string $html, string $componente): string
    {
        foreach ($this->snapshotsDe($html) as $s) {
            if ($s['nombre'] === $componente) {
                return $s['snapshot'];
            }
        }
        $this->fail("La página no tiene el componente {$componente}.");
    }

    /**
     * @param  array<string, mixed>  $updates
     * @param  list<array{0: string, 1?: list<mixed>}>  $calls  [método, parámetros]
     */
    protected function postLivewire(string $snapshot, array $updates = [], array $calls = [], array $extra = []): TestResponse
    {
        return $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), $extra + [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => (object) $updates,
                'calls' => array_map(fn ($c) => ['path' => '', 'method' => $c[0], 'params' => $c[1] ?? []], $calls),
            ]],
        ]);
    }

    /** Snapshot nuevo que devolvió una respuesta de update (para encadenar interacciones). */
    protected function snapshotNuevo(TestResponse $respuesta): string
    {
        return $respuesta->json('components.0.snapshot');
    }
}
