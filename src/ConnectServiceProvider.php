<?php

namespace BaseOS\Connect;

use BaseOS\Connect\Console\ConnectCommand;
use BaseOS\Connect\Console\ConnectConnectionsCommand;
use BaseOS\Connect\Console\ConnectDoctorCommand;
use BaseOS\Connect\Console\ConnectInstallCommand;
use BaseOS\Connect\Console\ConnectPairCommand;
use BaseOS\Connect\Contracts\ContentHandler;
use BaseOS\Connect\Http\ReceiverController;
use BaseOS\Connect\Http\VerifySignature;
use BaseOS\Connect\Support\CredentialStore;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ConnectServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/connect.php', 'baseos-connect');

        $this->app->singleton(CredentialStore::class, fn () => new CredentialStore);

        $this->app->bind(ContentHandler::class, fn ($app) => $app->make((string) config('baseos-connect.handler')));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ConnectCommand::class,
                ConnectPairCommand::class,
                ConnectDoctorCommand::class,
                ConnectConnectionsCommand::class,
                ConnectInstallCommand::class,
            ]);
        }

        $this->publishes([
            __DIR__.'/../config/connect.php' => config_path('baseos-connect.php'),
        ], 'baseos-connect-config');

        if (config('baseos-connect.routes', true)) {
            // Không qua nhóm «web» → không CSRF / session; xác thực bằng chữ ký HMAC.
            Route::prefix(trim((string) config('baseos-connect.receiver_path', '/baseos'), '/'))
                ->group(function () {
                    Route::get('health', [ReceiverController::class, 'health'])->name('baseos-connect.health');
                    Route::post('commands', [ReceiverController::class, 'commands'])
                        ->middleware(VerifySignature::class)
                        ->name('baseos-connect.commands');
                });
        }
    }
}
