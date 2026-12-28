<?php
declare(strict_types=1);

namespace Tds\ApiGateway\Tests\Support;

use PHPUnit\Framework\TestCase;
use Slim\App;
use Slim\Factory\AppFactory;
use Tds\ApiGateway\Dispatch\InProcessDispatcher;
use Tds\ApiGateway\Support\AfterResponse;

final class AfterResponseTest extends TestCase
{
    private string $dir;
    /** @var list<array<string,mixed>> */
    private array $ticks = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/tds-gw-tick-' . bin2hex(random_bytes(5));
        mkdir($this->dir);
        file_put_contents($this->dir . '/.env', "JOB_KEY=aus-dem-dienst\n");
    }

    protected function tearDown(): void
    {
        array_map('unlink', [...glob($this->dir . '/{,.}[!.]*', GLOB_BRACE) ?: []]);
        rmdir($this->dir);
    }

    private function after(bool $canFinish = true): AfterResponse
    {
        $dispatcher = new InProcessDispatcher(['frontend' => [$this->dir, 'X']], function (string $dir): App {
            \Dotenv\Dotenv::createImmutable($dir)->load();
            $app = AppFactory::create();
            $app->post('/jobs/tick', function ($req, $res) {
                $this->ticks[] = ['env' => $_ENV['JOB_KEY'] ?? null, 'internal' => $req->getAttribute('tds.internal-tick'), 'login' => $req->getHeaderLine('Authorization') . $req->getHeaderLine('Cookie')];
                return $res;
            });
            return $app;
        });
        return new AfterResponse($dispatcher, 'frontend', $this->dir, static fn (): bool => $canFinish);
    }

    public function testOneRequestAMinuteTicksWithTheServicesOwnEnv(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer visitor';
        self::assertTrue($this->after()->run('/content/blog'));
        self::assertFalse($this->after()->run('/content/blog'));
        self::assertSame([['env' => 'aus-dem-dienst', 'internal' => true, 'login' => '']], $this->ticks);
        self::assertArrayNotHasKey('JOB_KEY', $_ENV);

        touch($this->dir . '/.jobs-tick', time() - 61);
        self::assertTrue($this->after()->run('/content/blog'));
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    public function testNeverMakesAVisitorWaitAndNeverTicksOnATick(): void
    {
        self::assertFalse($this->after(false)->run('/content/blog'));
        self::assertFalse($this->after()->run('/jobs/tick'));
        self::assertSame([], $this->ticks);
    }
}
