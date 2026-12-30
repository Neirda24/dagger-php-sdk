<?php

declare(strict_types=1);

namespace Dagger\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[Group('unit')]
#[CoversNothing]
class GenerateCommandTest extends TestCase
{
    private string $module;

    protected function setUp(): void
    {
        $this->module = sys_get_temp_dir() . '/dagger-generate-' . bin2hex(random_bytes(8));
        mkdir("$this->module/src", recursive: true);
        mkdir("$this->module/vendor");
        $autoload = var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true);
        $source = var_export("$this->module/src/Broken.php", true);
        file_put_contents("$this->module/vendor/autoload.php", "<?php require $autoload; require $source;");
    }

    protected function tearDown(): void
    {
        unlink("$this->module/src/Broken.php");
        unlink("$this->module/vendor/autoload.php");
        rmdir("$this->module/src");
        rmdir("$this->module/vendor");
        rmdir($this->module);
    }

    #[Test]
    public function itReportsARefusedSignatureWithoutTheTraceOfTheSdk(): void
    {
        $process = $this->generate('?string $tag');

        self::assertSame(1, $process->getExitCode());
        self::assertStringStartsWith('dagger-module: BrokenModule\Broken::build() (', $process->getErrorOutput());
        self::assertStringEndsWith("- 'string \$tag' if the caller must give it.\n", $process->getErrorOutput());
    }

    #[Test]
    public function itKeepsTheTraceOfAnyOtherError(): void
    {
        $process = $this->generate('int|string $tag');

        self::assertSame(1, $process->getExitCode());
        self::assertStringStartsWith(
            'dagger-module: Dagger\Exception\UnsupportedType: ',
            $process->getErrorOutput(),
        );
        self::assertStringContainsString("\n#0 ", $process->getErrorOutput());
    }

    private function generate(string $argument): Process
    {
        file_put_contents("$this->module/src/Broken.php", <<<PHP
            <?php
            namespace BrokenModule;
            #[\Dagger\Attribute\DaggerObject]
            class Broken
            {
                #[\Dagger\Attribute\DaggerFunction]
                public function build($argument): void {}
            }
            PHP);

        $process = new Process(
            [
                PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0',
                dirname(__DIR__, 3) . '/bin/dagger-module', 'generate',
                '--name', 'broken', '--client-version', 'v1.0.0', '--output', "$this->module/out",
            ],
            $this->module,
        );
        $process->run();

        return $process;
    }
}
