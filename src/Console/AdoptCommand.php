<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console;

use Core45\VideoCore\Adopt\AdoptionAnalyzer;
use Core45\VideoCore\Adopt\AdoptionReport;
use Core45\VideoCore\Adopt\MissingRules;
use Core45\VideoCore\Adopt\ReportFile;
use Core45\VideoCore\Adopt\RuleAdder;
use Core45\VideoCore\Adopt\StoredUrl;
use Core45\VideoCore\Adopt\UrlFixer;
use Core45\VideoCore\Adopt\VideoBucket;
use Core45\VideoCore\Adopt\VideoEntry;
use Core45\VideoCore\Contracts\VideoCoreApi;
use Core45\VideoCore\Exceptions\VideoCoreApiException;
use Core45\VideoCore\Exceptions\VideoCoreException;
use Core45\VideoCore\Exceptions\VideoCoreNotConfigured;
use Core45\VideoCore\Exceptions\VideoCoreUnavailable;
use Core45\VideoCore\Library\CurrentAccount;
use Core45\VideoCore\Library\UsedInReference;
use Core45\VideoCore\Sync\SyncMode;
use Core45\VideoCore\Sync\SyncOutcome;
use Core45\VideoCore\Sync\SyncSettings;
use Core45\VideoCore\Sync\VideoSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * `videocore:adopt`: brings the shop's existing content under the package. Reports every VideoCore, Vimeo
 * and YouTube URL in the content, classifies each VideoCore video against the mirror and, only when asked,
 * rewrites non-canonical URLs (`--fix-urls`) and adds missing embed rules (`--add-rules`). It never switches
 * protection on or off and never deletes. With `--dry-run`, or with no action option, it changes nothing in
 * the content or at VideoCore (the incremental sync before it only refreshes the local mirror).
 *
 * Exit code 0 nothing to fix by hand, 1 errors found (a video that cannot play or is unknown to this
 * account, a protected video on public content, an embed link on a foreign VideoCore host), 2 could not
 * run. The dry run is the re-check of values stored while the package was not configured.
 */
#[Description('Report, and optionally fix, the existing video URLs of the shop content')]
#[Signature('videocore:adopt
        {--dry-run : Report only; change nothing}
        {--fix-urls : Rewrite non-canonical VideoCore URLs in the content}
        {--add-rules : Add missing embed rules for the shop origins}
        {--no-sync : Skip the incremental sync that runs first}
        {--report= : Write the findings to this file (CSV, or JSON when the name ends in .json)}
        {--force : Overwrite the report file when it exists}')]
final class AdoptCommand extends Command
{
    public function handle(VideoCoreApi $api, VideoSynchronizer $synchronizer, AdoptionAnalyzer $analyzer, UrlFixer $fixer, RuleAdder $ruleAdder): int
    {
        $report = $this->option('report');
        $path = is_string($report) && $report !== '' ? $report : null;
        $dryRun = (bool) $this->option('dry-run');
        $fixUrls = (bool) $this->option('fix-urls') && ! $dryRun;
        $addRules = (bool) $this->option('add-rules') && ! $dryRun;

        if ($path !== null) {
            $problem = ReportFile::problem($path, (bool) $this->option('force'));

            if ($problem !== null) {
                $this->error(__('videocore::adopt.report.'.$problem, ['path' => $path]));

                return 2;
            }
        }

        $baseUrl = config('videocore.url');

        if (! is_string($baseUrl) || trim($baseUrl) === '') {
            $this->error(__('videocore::adopt.cannot_run.not_configured'));

            return 2;
        }

        $this->line((string) __($dryRun || (! $fixUrls && ! $addRules) ? 'videocore::adopt.mode.report' : 'videocore::adopt.mode.changes'));

        if (! (bool) $this->option('no-sync') && ! $this->syncFirst($synchronizer)) {
            return 2;
        }

        $accountId = $this->accountId($api);

        if ($accountId === null) {
            return 2;
        }

        $result = $analyzer->analyze($accountId, $baseUrl);

        $this->printFindings($result);

        if ($fixUrls) {
            $this->fixUrls($fixer, $result, $baseUrl);
        } elseif ($result->nonCanonical !== []) {
            $this->line((string) __('videocore::adopt.fix_urls.hint'));
        }

        if ($addRules) {
            $this->addRules($ruleAdder, $result->missingRules);
        } elseif ($result->missingRules !== []) {
            $this->line((string) __('videocore::adopt.rules.hint'));
        }

        $this->nextSteps($result, $fixUrls, $addRules);

        if ($path !== null) {
            if (ReportFile::write($path, $result)) {
                $this->info(__('videocore::adopt.report.written', ['path' => $path]));
            } else {
                $this->error(__('videocore::adopt.report.failed', ['path' => $path]));

                return 2;
            }
        }

        return $result->errorCount() > 0 ? 1 : 0;
    }

    private function syncFirst(VideoSynchronizer $synchronizer): bool
    {
        $result = $synchronizer->run(SyncMode::Incremental, SyncSettings::maxSeconds());

        if ($result->outcome === SyncOutcome::Failed) {
            $this->error((string) __('videocore::adopt.cannot_run.sync_failed', ['reason' => __('videocore::sync.failure.'.$result->failureKey())]));

            return false;
        }

        if ($result->outcome === SyncOutcome::Partial) {
            $this->error((string) __('videocore::adopt.cannot_run.sync_partial'));

            return false;
        }

        $this->line((string) __($result->outcome === SyncOutcome::Skipped ? 'videocore::adopt.sync.skipped' : 'videocore::adopt.sync.done'));

        return true;
    }

    private function accountId(VideoCoreApi $api): ?string
    {
        try {
            $accountId = $api->account()->accountId;
        } catch (VideoCoreNotConfigured) {
            $this->error((string) __('videocore::adopt.cannot_run.not_configured'));

            return null;
        } catch (VideoCoreUnavailable) {
            $this->error((string) __('videocore::adopt.cannot_run.unreachable'));

            return null;
        } catch (VideoCoreApiException|VideoCoreException $exception) {
            $this->error((string) __('videocore::adopt.cannot_run.api_error', ['message' => OutputFormatter::escape($exception->getMessage())]));

            return null;
        }

        CurrentAccount::remember($accountId);

        return $accountId;
    }

    private function printFindings(AdoptionReport $report): void
    {
        $counts = $report->bucketCounts();

        $this->newLine();
        $this->info((string) __('videocore::adopt.references.title', ['videos' => count($report->videos)]));

        $rows = [];

        foreach ($report->videos as $video) {
            foreach ($video->references as $reference) {
                $rows[] = [
                    $video->videoId,
                    __('videocore::adopt.bucket.'.$video->bucket->value),
                    __('videocore::library.used_in.types.'.$reference->type->value),
                    $reference->contentId ?? '-',
                    $reference->locale ?? '-',
                    $reference->title,
                    __('videocore::adopt.audience.'.($reference->isLessonContext() ? 'lesson' : 'public')),
                    $video->urlOf($reference),
                ];
            }
        }

        $this->printTable(['video', 'status', 'type', 'id', 'locale', 'title', 'audience', 'url'], $rows);

        $this->newLine();
        $this->info((string) __('videocore::adopt.classification.title'));

        foreach (VideoBucket::cases() as $bucket) {
            $this->line('  '.__('videocore::adopt.bucket.'.$bucket->value).': '.$counts[$bucket->value]);
        }

        $this->section('both_contexts', $report->bothContexts(), fn (VideoEntry $video): array => [$video->videoId, (string) $video->title], ['video', 'title']);
        $this->section('protected_public', $report->protectedOnPublic(), fn (VideoEntry $video): array => [$video->videoId, (string) $video->title], ['video', 'title'], true);
        $this->section('unknown_videos', $report->unknownVideos(), fn (VideoEntry $video): array => [$video->videoId, implode(', ', array_map(static fn (UsedInReference $reference): string => __('videocore::library.used_in.types.'.$reference->type->value).' #'.($reference->contentId ?? '-').' ('.($reference->locale ?? '-').')', $video->references))], ['video', 'used in'], true);
        $this->section('foreign_host', $report->foreignHost, fn (StoredUrl $url): array => [(string) $url->foreignHost, __('videocore::library.used_in.types.'.$url->type->value), $url->contentId ?? '-', $url->locale ?? '-', $url->title, $url->url], ['host', 'type', 'id', 'locale', 'title', 'url'], true);
        $this->section('invalid_embed', $report->invalidEmbeds, fn (StoredUrl $url): array => [__('videocore::library.used_in.types.'.$url->type->value), $url->contentId ?? '-', $url->locale ?? '-', $url->title, $url->url], ['type', 'id', 'locale', 'title', 'url'], true);
        $this->section('other_videos', $report->otherVideos, fn (StoredUrl $url): array => [$url->vendor, __('videocore::library.used_in.types.'.$url->type->value), $url->contentId ?? '-', $url->locale ?? '-', $url->title, $url->url], ['host', 'type', 'id', 'locale', 'title', 'url']);
        $this->section('non_canonical', $report->nonCanonical, fn (StoredUrl $url): array => [__('videocore::library.used_in.types.'.$url->type->value), $url->contentId ?? '-', $url->locale ?? '-', $url->title, $url->url, implode(', ', array_map(static fn (string $reason): string => (string) __('videocore::adopt.reason.'.$reason), $url->reasons))], ['type', 'id', 'locale', 'title', 'url', 'reason']);
        $this->section('missing_rules', $report->missingRules, fn (MissingRules $missing): array => [$missing->videoId, (string) $missing->title, implode(', ', $missing->origins)], ['video', 'title', 'origins']);
    }

    /**
     * @param  list<object>  $items
     * @param  callable(mixed): array<int, mixed>  $row
     * @param  list<string>  $headers
     */
    private function section(string $key, array $items, callable $row, array $headers, bool $isError = false): void
    {
        $this->newLine();
        $line = (string) __('videocore::adopt.'.$key.'.title', ['count' => count($items)]);
        $isError && $items !== [] ? $this->error($line) : $this->info($line);
        $this->printTable($headers, array_map($row, $items));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array<int, mixed>>  $rows
     */
    private function printTable(array $headers, array $rows): void
    {
        if ($rows !== []) {
            $this->table($headers, array_map(static fn (array $row): array => array_map(
                static fn (mixed $cell): mixed => is_string($cell) ? OutputFormatter::escape($cell) : $cell,
                $row,
            ), $rows));
        }
    }

    private function fixUrls(UrlFixer $fixer, AdoptionReport $report, string $baseUrl): void
    {
        $result = $fixer->fix($report->nonCanonical, $baseUrl);

        $this->newLine();
        $this->info((string) __('videocore::adopt.fix_urls.done', ['fixed' => count($result['fixed']), 'skipped' => count($result['skipped']), 'failed' => count($result['failed'])]));

        foreach ($result['failed'] as $failure) {
            $this->warn('  '.__('videocore::library.used_in.types.'.$failure['url']->type->value).' #'.$failure['url']->contentId.' ('.$failure['url']->locale.'): '.OutputFormatter::escape((string) $failure['error']));
        }

        foreach ($result['skipped'] as $url) {
            if ($url->contentId === null) {
                $this->line('  '.__('videocore::adopt.fix_urls.promo'));
            }
        }
    }

    /**
     * @param  list<MissingRules>  $missing
     */
    private function addRules(RuleAdder $ruleAdder, array $missing): void
    {
        $result = $ruleAdder->add($missing);

        $this->newLine();
        $this->info((string) __('videocore::adopt.rules.done', ['added' => count($result['added']), 'present' => $result['present'], 'refused' => count($result['refused'])]));

        foreach ($result['refused'] as $refusal) {
            $this->warn('  '.OutputFormatter::escape($refusal['video'].' '.$refusal['origin'].': '.$refusal['reason']));
        }
    }

    private function nextSteps(AdoptionReport $report, bool $fixedUrls, bool $addedRules): void
    {
        $steps = [];

        if ($report->errorCount() > 0) {
            $steps[] = 'errors';
        }

        if ($report->foreignHost !== []) {
            $steps[] = 'foreign_host';
        }

        if ($report->invalidEmbeds !== []) {
            $steps[] = 'invalid_embed';
        }

        if ($report->bothContexts() !== []) {
            $steps[] = 'split';
        }

        if ($report->nonCanonical !== [] && ! $fixedUrls) {
            $steps[] = 'fix_urls';
        }

        if ($report->missingRules !== [] && ! $addedRules) {
            $steps[] = 'add_rules';
        }

        if ($report->otherVideos !== []) {
            $steps[] = 'migrate';
        }

        $this->newLine();

        if ($steps === []) {
            $this->info((string) __('videocore::adopt.next.nothing'));

            return;
        }

        $this->info((string) __('videocore::adopt.next.title'));

        foreach ($steps as $step) {
            $this->line('  - '.__('videocore::adopt.next.'.$step));
        }
    }
}
