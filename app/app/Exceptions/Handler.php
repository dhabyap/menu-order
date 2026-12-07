<?php

namespace App\Exceptions;

use App\Services\EventLogger;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // A throttled admin login never reaches the controller, so the
        // "login locked" event has to be recorded here. Returning null keeps
        // Laravel's default 429 response.
        $this->renderable(function (ThrottleRequestsException $e, $request) {
            if ($request->is('admin/login')) {
                EventLogger::rejected('admin.login.throttled', [
                    'route' => 'admin.login.post',
                    'status' => 429,
                ]);
            }

            return null;
        });
    }
}
