<?php

namespace JeffersonGoncalves\Filament\ScannerGuard\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JeffersonGoncalves\Filament\ScannerGuard\ScannerGuardPlugin;
use JeffersonGoncalves\ScannerGuard\Models\ScannerGuardAgent;
use JeffersonGoncalves\ScannerGuard\ScannerGuard;

/**
 * Asks the chosen servers' agents to update to a scanner-guard-agent release
 * (core 2.13+, agents 2.14.0+). Each one takes it in its next pull, only if
 * it is newer than its own, from GitHub, checksum checked.
 */
class UpdateAgentsAction extends Action
{
    public const RELEASES = 'https://api.github.com/repos/jeffersongoncalves/scanner-guard-agent/releases/latest';

    public static function getDefaultName(): ?string
    {
        return 'updateAgents';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-scanner-guard::default.agent_update.label'))
            ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
            ->modalDescription(__('filament-scanner-guard::default.agent_update.description'))
            ->visible(fn (): bool => ScannerGuardPlugin::updatesAgents())
            ->schema([
                TextInput::make('version')
                    ->label(__('filament-scanner-guard::default.agent_update.version'))
                    ->helperText(__('filament-scanner-guard::default.agent_update.version_help'))
                    ->required()
                    ->regex(ScannerGuardAgent::RELEASE_VERSION)
                    ->default(fn (): ?string => static::latestRelease()),
                Select::make('sources')
                    ->label(__('filament-scanner-guard::default.agent_update.sources'))
                    ->multiple()
                    ->required()
                    ->options(fn (): array => ScannerGuardAgent::query()->orderBy('source')->pluck('source', 'source')->all())
                    ->default(fn (): array => ScannerGuardAgent::query()->orderBy('source')->pluck('source')->all()),
            ])
            ->action(function (array $data): void {
                $count = app(ScannerGuard::class)->requestAgentUpdate(array_values((array) $data['sources']), (string) $data['version']);

                Notification::make()
                    ->title(__('filament-scanner-guard::default.agent_update.sent', ['count' => $count, 'version' => $data['version']]))
                    ->success()
                    ->send();
            });
    }

    /**
     * The latest scanner-guard-agent release on GitHub, null when it can't be
     * told (offline, rate limited). Cached for an hour.
     */
    public static function latestRelease(): ?string
    {
        $cached = Cache::get('filament-scanner-guard.agent-release');
        if (is_string($cached)) {
            return $cached; // kept an hour from when it was fetched, not renewed by reads
        }

        $tag = rescue(fn (): mixed => Http::timeout(3)->acceptJson()->get(static::RELEASES)->json('tag_name'), null, false);

        if (! is_string($tag) || ! preg_match(ScannerGuardAgent::RELEASE_VERSION, $tag)) {
            return null;
        }

        Cache::put('filament-scanner-guard.agent-release', $tag, 3600);

        return $tag;
    }
}
