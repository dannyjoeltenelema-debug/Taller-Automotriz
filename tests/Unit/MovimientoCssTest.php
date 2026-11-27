<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Reglas del movimiento verificadas sobre el CSS fuente (resources/css/movimiento.css):
 * solo opacity/transform, duraciones ≤ 250 ms salvo las excepciones nombradas, nada de rebotes, glow ni sombras
 * animadas, y las únicas animaciones en bucle (spinner, shimmer, pulso) se apagan con prefers-reduced-motion.
 */
class MovimientoCssTest extends TestCase
{
    /** Animaciones que pueden durar más de 250 ms (o repetirse) porque el diseño las pide así. */
    private const EXCEPCIONES_LARGAS = ['mov-apaga', 'mov-giro', 'mov-shimmer', 'mov-pulso'];

    /** Las únicas en bucle. */
    private const EN_BUCLE = ['mov-giro', 'mov-shimmer', 'mov-pulso'];

    private function css(): string
    {
        // Sin comentarios: solo cuentan las declaraciones.
        return preg_replace('#/\*.*?\*/#s', '', file_get_contents(__DIR__.'/../../resources/css/movimiento.css'));
    }

    /** El CSS fuera del bloque prefers-reduced-motion (el de dentro solo apaga cosas). */
    private function cssSinReducido(): string
    {
        return (string) preg_replace('/@media \(prefers-reduced-motion: reduce\)\s*\{.*\}\s*$/s', '', $this->css());
    }

    private function bloqueReducido(): string
    {
        preg_match('/@media \(prefers-reduced-motion: reduce\)\s*\{(.*)\}\s*$/s', $this->css(), $m);

        return $m[1] ?? '';
    }

    public function test_solo_se_animan_opacity_y_transform(): void
    {
        preg_match_all('/transition:\s*([^;]+);/', $this->css(), $m);
        foreach ($m[1] as $decl) {
            foreach (explode(',', $decl) as $parte) {
                $prop = strtok(trim($parte), ' ');
                $this->assertContains($prop, ['opacity', 'transform', 'none'], "transition sobre '{$prop}'");
            }
        }

        preg_match_all('/@keyframes\s+[\w-]+\s*\{(.+?\})\s*\}/s', $this->css(), $k);
        foreach ($k[1] as $cuerpo) {
            preg_match_all('/([\w-]+)\s*:/', $cuerpo, $props);
            foreach ($props[1] as $prop) {
                $this->assertContains($prop, ['opacity', 'transform'], "keyframe anima '{$prop}'");
            }
        }
    }

    public function test_duraciones_cortas_y_sin_efectos_prohibidos(): void
    {
        $css = $this->css();
        preg_match_all('/--mov-\w+:\s*(\d+)ms/', $css, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $ms) {
            $this->assertGreaterThanOrEqual(120, (int) $ms);
            $this->assertLessThanOrEqual(250, (int) $ms);
        }

        // Duraciones escritas a mano: solo las excepciones nombradas.
        preg_match_all('/animation:[^;]*?\b(\d+(?:\.\d+)?)(ms|s)\b[^;]*;/', $css, $d, PREG_SET_ORDER);
        foreach ($d as [$decl, $n, $u]) {
            $ms = $u === 's' ? (float) $n * 1000 : (float) $n;
            $excepcion = collect(self::EXCEPCIONES_LARGAS)->contains(fn ($k) => str_contains($decl, $k));
            $this->assertTrue($ms <= 250 || $excepcion, "duración larga: {$decl}");
        }
        // El brillo del botón acento es una transición única por hover (no un bucle) de menos de medio segundo.
        preg_match_all('/transition:\s*transform\s+(\d+)ms/', $css, $t);
        foreach ($t[1] as $ms) {
            $this->assertLessThanOrEqual(450, (int) $ms);
        }

        foreach (['cubic-bezier(.68', 'box-shadow', 'filter:', 'bounce', 'spring', 'alternate'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $css);
        }
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function test_los_bucles_son_solo_los_nombrados_y_se_apagan_con_movimiento_reducido(): void
    {
        preg_match_all('/([^{}]+)\{[^{}]*animation:\s*([\w-]+)[^;]*infinite[^;]*;/', $this->cssSinReducido(), $m, PREG_SET_ORDER);
        $this->assertNotEmpty($m);
        $reducido = $this->bloqueReducido();
        foreach ($m as [, $selector, $animacion]) {
            $this->assertContains($animacion, self::EN_BUCLE, "animación en bucle no permitida: {$animacion}");
            $this->assertStringContainsString(trim($selector), $reducido, "el bucle de '".trim($selector)."' no se apaga con prefers-reduced-motion");
        }
    }

    public function test_los_degradados_solo_en_el_brillo_y_el_shimmer(): void
    {
        preg_match_all('/([^{}]+)\{[^{}]*gradient/', $this->cssSinReducido(), $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $selector) {
            $this->assertContains(trim($selector), ['.btn-acento::after', '.skel::after'], "degradado fuera de lugar: {$selector}");
        }
    }
}
