<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repositories\Contracts\MessageRepository;
use App\Repositories\Contracts\RoomRepository;
use App\Repositories\Contracts\UserRepository;
use App\Services\AuthService;
use App\Services\BroadcastPublisher;
use App\Services\MessageService;
use App\Services\RoomService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class OctaneSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_repositories_and_services_are_not_singletons(): void
    {
        foreach ([
            UserRepository::class, RoomRepository::class, MessageRepository::class,
            AuthService::class, RoomService::class, MessageService::class, BroadcastPublisher::class,
        ] as $abstract) {
            $this->assertFalse($this->app->isShared($abstract), "{$abstract} não deve ser singleton");
            $this->assertNotSame($this->app->make($abstract), $this->app->make($abstract));
        }
    }

    public function test_app_code_has_no_mutable_static_properties(): void
    {
        $offenders = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (preg_match('/\bstatic\s+(?:\??[\w\\\\|]+\s+)?\$\w+/', $file->getContents())) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'Estado estático persiste entre requests no Octane');
    }

    public function test_authenticated_user_does_not_leak_between_requests(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->withToken($alice->createToken('t')->plainTextToken)
            ->getJson('/api/v1/me')->assertJsonPath('data.id', $alice->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($bob->createToken('t')->plainTextToken)
            ->getJson('/api/v1/me')->assertJsonPath('data.id', $bob->id);

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson('/api/v1/me')->assertUnauthorized();
    }
}
