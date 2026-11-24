<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Guardas del modal único (<x-modal>): evita que vuelvan el overlay recortado y el "microcorte negro". */
class ModalGlobalTest extends TestCase
{
    public function test_ninguna_vista_dibuja_un_modal_propio_ni_usa_view_transitions(): void
    {
        $vistas = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/views/livewire'));
        foreach ($vistas as $archivo) {
            if (! $archivo->isFile()) {
                continue;
            }
            $html = file_get_contents($archivo->getPathname());
            foreach (['modal-back', 'class="modal"', 'modal-fondo', 'wire:transition'] as $prohibido) {
                $this->assertStringNotContainsString($prohibido, $html, $archivo->getFilename().": use <x-modal> en vez de {$prohibido}");
            }
        }
    }

    public function test_el_modal_se_teletransporta_y_se_muestra_con_x_show(): void
    {
        $modal = file_get_contents(__DIR__.'/../../resources/views/components/modal.blade.php');
        $this->assertStringContainsString('x-teleport="body"', $modal);
        $this->assertStringContainsString('x-show="abierto"', $modal);
        $this->assertStringContainsString('aria-modal="true"', $modal);
    }

    /** Un transform (o una animación que queda aplicada) en el contenedor de la página recortaba el fondo del modal. */
    public function test_el_contenedor_de_la_pagina_no_deja_animaciones_aplicadas(): void
    {
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents(__DIR__.'/../../resources/css/movimiento.css'));
        preg_match_all('/\.(?:pagina-entra|anim-aparece[\w-]*)\s*\{\s*animation:([^;]+);/', $css, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $animacion) {
            $this->assertStringNotContainsString('both', $animacion);
            $this->assertStringNotContainsString('forwards', $animacion);
        }
        $this->assertMatchesRegularExpression('/\.pagina-entra\s*\{\s*animation:\s*mov-fade /', $css);
    }
}
