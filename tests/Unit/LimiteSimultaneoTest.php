<?php
namespace Tests\Unit;

use App\Middleware\LimiteSimultaneo;
use PHPUnit\Framework\TestCase;

final class LimiteSimultaneoTest extends TestCase {
    private string $dir;

    protected function setUp(): void {
        $this->dir = sys_get_temp_dir() . '/limite-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void {
        array_map('unlink', glob("{$this->dir}/*") ?: []);
        @rmdir($this->dir);
    }

    public function testRechazaElQueSuperaElTopeYNoAfectaAOtros(): void {
        $a = LimiteSimultaneo::tomarLugar('usuario-1', 2, $this->dir);
        $b = LimiteSimultaneo::tomarLugar('usuario-1', 2, $this->dir);

        $this->assertIsResource($a);
        $this->assertIsResource($b);
        $this->assertNull(LimiteSimultaneo::tomarLugar('usuario-1', 2, $this->dir));
        $this->assertIsResource(LimiteSimultaneo::tomarLugar('usuario-2', 2, $this->dir));
    }

    public function testElLugarSeLiberaAlTerminarElPedido(): void {
        $lugar = LimiteSimultaneo::tomarLugar('usuario-1', 1, $this->dir);
        $this->assertNull(LimiteSimultaneo::tomarLugar('usuario-1', 1, $this->dir));

        fclose($lugar);

        $this->assertIsResource(LimiteSimultaneo::tomarLugar('usuario-1', 1, $this->dir));
    }

    public function testSiNoSePuedeUsarElDirectorioNoBloquea(): void {
        file_put_contents($this->dir, '');
        try {
            $this->assertFalse(LimiteSimultaneo::tomarLugar('usuario-1', 1, $this->dir));
        } finally {
            unlink($this->dir);
        }
    }
}
