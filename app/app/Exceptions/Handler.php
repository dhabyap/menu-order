<?php

namespace App\Exceptions;

use App\Services\EventLogger;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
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

        // Gracefully recover when a CSRF token expires on the login or auth forms
        // instead of leaving the user on a dead-end 419 Page Expired screen.
        $this->renderable(function (Throwable $e, $request) {
            $isCsrfMismatch = $e instanceof TokenMismatchException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419);

            if (! $isCsrfMismatch || $request->expectsJson()) {
                return null;
            }

            if ($request->is('admin/login')) {
                return redirect()->route('admin.login')
                    ->withInput($request->except('password'))
                    ->withErrors(['email' => 'Sesi halaman login telah berakhir. Silakan coba masuk kembali.']);
            }

            if ($request->is('admin/logout')) {
                return redirect()->route('admin.login')
                    ->with('success', 'Sesi Anda sudah berakhir.');
            }

            return null;
        });
    }
}
