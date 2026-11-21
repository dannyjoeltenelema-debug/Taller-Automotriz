<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use Illuminate\Support\Env;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Causa real del modal "404 Not Found" en /panel/ordenes/nueva (ver docs/ARQUITECTURA.md §8.8).
 *
 * Apache de Laragon corre PHP como módulo (mod_php ZTS, mpm_winnt): un solo proceso con muchos hilos.
 * putenv()/getenv() usan el entorno de ese proceso, compartido entre peticiones concurrentes, y PHP
 * lo restaura al terminar cada petición. Con el adaptador putenv activo, Laravel veía la variable
 * puesta por OTRO hilo, no la escribía en su petición (repositorio inmutable) y al terminar ese otro
 * hilo se quedaba sin APP_KEY / APP_DEBUG / DB_*: sin APP_KEY cambia el hash del endpoint de Livewire
 * (livewire-<hash>/update) y la petición cae en un 404.
 */
class EntornoConcurrenteTest extends TestCase
{
    private const VARIABLE = 'TALLER_PRUEBA_HILO';

    public function test_el_adaptador_putenv_esta_desactivado(): void
    {
        $this->assertFalse((new ReflectionProperty(Env::class, 'putenv'))->getValue(),
            'bootstrap/app.php debe llamar a Env::disablePutenv() antes de cargar el .env.');
    }

    public function test_una_variable_del_env_no_se_pierde_cuando_otro_hilo_restaura_el_entorno(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'env-hilos-'.getmypid().'-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.DIRECTORY_SEPARATOR.'.env', self::VARIABLE."=propio\n");

        $repositorio = new ReflectionProperty(Env::class, 'repository');
        $original = $repositorio->getValue();

        try {
            $repositorio->setValue(null, null); // repositorio nuevo, como en una petición nueva

            putenv(self::VARIABLE.'=de-otro-hilo');            // otro hilo ya cargó su .env en el proceso
            Dotenv::create(Env::getRepository(), $dir)->safeLoad(); // esta petición carga el suyo
            putenv(self::VARIABLE);                             // el otro hilo terminó: PHP restaura el entorno

            $this->assertSame('propio', Env::get(self::VARIABLE));
        } finally {
            putenv(self::VARIABLE);
            unset($_ENV[self::VARIABLE], $_SERVER[self::VARIABLE]);
            $repositorio->setValue(null, $original);
            @unlink($dir.DIRECTORY_SEPARATOR.'.env');
            @rmdir($dir);
        }
    }
}
