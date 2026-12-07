<?php

namespace App\Providers;

use App\Repositories\Contracts\MessageRepository;
use App\Repositories\Contracts\RoomRepository;
use App\Repositories\Contracts\UserRepository;
use App\Repositories\Eloquent\EloquentMessageRepository;
use App\Repositories\Eloquent\EloquentRoomRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        UserRepository::class => EloquentUserRepository::class,
        RoomRepository::class => EloquentRoomRepository::class,
        MessageRepository::class => EloquentMessageRepository::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('messages', function (Request $request) {
            $room = $request->route('room');
            $roomId = is_object($room) ? $room->getKey() : $room;

            return Limit::perMinute(config('chat.messages_per_minute'))
                ->by($request->user()?->id.':'.$roomId);
        });
    }
}
