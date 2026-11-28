<?php

namespace Tests\Feature;

use App\Livewire\Clientes\Listado;
use App\Livewire\Ordenes\RegistroRapido;
use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Reglas de cliente (App\Support\ReglasCliente): las mismas en Clientes y en el registro rápido de la OT. */
class ClienteValidacionesTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private const VALIDO = ['tipo_documento' => 'cedula', 'numero_documento' => '1715550008', 'nombres' => 'José Ñandú Güell', 'telefono' => '0991112222'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->administrador());
    }

    public static function invalidos(): array
    {
        return [
            'cédula con 9 dígitos' => [['numero_documento' => '171555000'], 'numero_documento'],
            'cédula con 11 dígitos' => [['numero_documento' => '17155500081'], 'numero_documento'],
            'cédula con letras' => [['numero_documento' => '17155500O8'], 'numero_documento'],
            'cédula con verificador incorrecto' => [['numero_documento' => '1715550009'], 'numero_documento'],
            'cédula repetida' => [['numero_documento' => '1722223334'], 'numero_documento'],
            'RUC con 12 dígitos' => [['tipo_documento' => 'ruc', 'numero_documento' => '171234567500'], 'numero_documento'],
            'RUC que no termina en 001' => [['tipo_documento' => 'ruc', 'numero_documento' => '1712345675002'], 'numero_documento'],
            'pasaporte de 16' => [['tipo_documento' => 'pasaporte', 'numero_documento' => 'AB12345678901234'], 'numero_documento'],
            'pasaporte con símbolos' => [['tipo_documento' => 'pasaporte', 'numero_documento' => 'AB#123'], 'numero_documento'],
            'tipo de documento inventado' => [['tipo_documento' => 'otro'], 'tipo_documento'],
            'nombre con números' => [['nombres' => 'Juan 2'], 'nombres'],
            'nombre con símbolos' => [['nombres' => 'Juan & Cía.'], 'nombres'],
            'nombre vacío' => [['nombres' => '   '], 'nombres'],
            'razón social con símbolo no permitido' => [['tipo_documento' => 'ruc', 'numero_documento' => '1712345675001', 'nombres' => 'Taller @ S.A.'], 'nombres'],
            'teléfono con 9 dígitos' => [['telefono' => '099111222'], 'telefono'],
            'teléfono que no empieza con 09' => [['telefono' => '0221112222'], 'telefono'],
            'teléfono con letras' => [['telefono' => '09911a2222'], 'telefono'],
            'teléfono con +593' => [['telefono' => '+593991112222'], 'telefono'],
            'correo inválido' => [['email' => 'sin-arroba'], 'email'],
            'empresa inexistente' => [['empresa_colaboradora_id' => '999999'], 'empresa_colaboradora_id'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_rechaza_lo_mismo_en_clientes_y_en_el_registro_rapido(array $cambios, string $campo): void
    {
        $datos = array_merge(self::VALIDO, $cambios);

        $lw = Livewire::test(Listado::class)->call('nuevo');
        foreach ($datos as $k => $v) {
            $lw->set($k, $v);
        }
        $lw->call('guardar')->assertHasErrors($campo);

        $lw = Livewire::test(RegistroRapido::class)->call('abrir');
        foreach ($datos as $k => $v) {
            $lw->set("cliente.{$k}", $v);
        }
        $lw->set('vehiculo.placa', 'PXX-1234')->set('vehiculo.marca', 'Kia')->set('vehiculo.modelo', 'Rio')->set('vehiculo.anio', '2020')->set('vehiculo.color', 'Rojo');
        // Con un documento ya registrado el registro rápido no da error: agrega el vehículo a ese cliente.
        $cambios === ['numero_documento' => '1722223334']
            ? $lw->assertSet('clienteExistenteId', Cliente::where('numero_documento', '1722223334')->value('id'))
            : $lw->call('guardar')->assertHasErrors("cliente.{$campo}");
    }

    public static function validos(): array
    {
        return [
            'cédula' => [[], ['numero_documento' => '1715550008', 'nombres' => 'José Ñandú Güell']],
            'RUC con razón social' => [['tipo_documento' => 'ruc', 'numero_documento' => '1712345675001', 'nombres' => 'Repuestos 24 & Cía. - S.A.'], ['nombres' => 'Repuestos 24 & Cía. - S.A.']],
            'pasaporte en minúsculas' => [['tipo_documento' => 'pasaporte', 'numero_documento' => 'ab123456'], ['numero_documento' => 'AB123456']],
            'correo con mayúsculas' => [['email' => ' Jose@Correo.EC '], ['email' => 'jose@correo.ec']],
            'espacios de más' => [['nombres' => '  María   José  ', 'direccion' => ' Av.  Amazonas '], ['nombres' => 'María José', 'direccion' => 'Av. Amazonas']],
            'opcionales vacíos' => [['email' => '', 'direccion' => ''], ['email' => null, 'direccion' => null, 'empresa_colaboradora_id' => null]],
        ];
    }

    #[DataProvider('validos')]
    public function test_acepta_y_normaliza(array $cambios, array $esperado): void
    {
        $lw = Livewire::test(Listado::class)->call('nuevo');
        foreach (array_merge(self::VALIDO, $cambios) as $k => $v) {
            $lw->set($k, $v);
        }
        $lw->call('guardar')->assertHasNoErrors()->assertSet('modal', false);

        $this->assertDatabaseHas('clientes', $esperado + ['telefono' => '0991112222']);
    }

    public function test_editar_conserva_su_propio_documento(): void
    {
        $c = Cliente::where('numero_documento', '1722223334')->firstOrFail();

        Livewire::test(Listado::class)->call('editar', $c->id)->set('nombres', 'Juan Carlos Pérez')->call('guardar')->assertHasNoErrors();
        $this->assertSame('Juan Carlos Pérez', $c->fresh()->nombres);
    }
}
