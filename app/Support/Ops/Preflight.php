<?php

declare(strict_types=1);

namespace App\Support\Ops;

use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Category;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Support\DemoCredentials;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The machine-checkable half of the go-live checklist (DEPLOYMENT §8.1).
 *
 * A checklist in a document gets ticked from memory at the end of a long day.
 * Everything here is something a computer can decide, so it gets decided —
 * leaving the human items (DNS, firewall, the restore drill) as the short list
 * that genuinely needs a person.
 *
 * The data checks matter as much as the config ones: an instance with no SLA
 * policy or no published article boots perfectly and is quietly broken. No
 * ticket gets a deadline, and every draft comes back ungrounded.
 */
final class Preflight
{
    /**
     * @return list<Check>
     */
    public function run(): array
    {
        return [
            $this->debug(),
            $this->appKey(),
            $this->appUrl(),
            $this->database(),
            $this->migrations(),
            $this->storage(),
            $this->anthropicKey(),
            $this->webhookSecret(),
            $this->mailer(),
            $this->retention(),
            $this->slaPolicies(),
            $this->categories(),
            $this->articles(),
            $this->demoMode(),
        ];
    }

    private function debug(): Check
    {
        return Config::boolean('app.debug')
            ? Check::fail('APP_DEBUG', 'Debug mode leaks stack traces and environment values to visitors.')
            : Check::pass('APP_DEBUG', 'off');
    }

    private function appKey(): Check
    {
        return Config::string('app.key') === ''
            ? Check::fail('APP_KEY', 'Not set: sessions and encrypted values cannot be trusted.')
            : Check::pass('APP_KEY', 'set');
    }

    private function appUrl(): Check
    {
        $url = Config::string('app.url');

        if (str_starts_with($url, 'https://')) {
            return Check::pass('APP_URL', $url);
        }

        // Not fatal on a local stack, and fatal-looking output there would train
        // people to ignore this tool.
        return Check::warn('APP_URL', "[{$url}] is not https — links in outbound mail will be insecure.");
    }

    private function database(): Check
    {
        try {
            DB::connection()->getPdo();

            return Check::pass('Database', (string) DB::connection()->getDatabaseName());
        } catch (Throwable $e) {
            return Check::fail('Database', $e->getMessage());
        }
    }

    private function migrations(): Check
    {
        try {
            $migrator = app(Migrator::class);
            $ran = $migrator->getRepository()->getRan();
            $files = $migrator->getMigrationFiles(database_path('migrations'));
            $pending = array_diff(array_keys($files), $ran);
        } catch (Throwable $e) {
            return Check::fail('Migrations', 'Cannot read the migrations table: '.$e->getMessage());
        }

        return $pending !== []
            ? Check::fail('Migrations', count($pending).' pending: run migrate --force before serving.')
            : Check::pass('Migrations', count($ran).' applied; none pending');
    }

    private function storage(): Check
    {
        try {
            $probe = 'preflight-'.uniqid().'.tmp';
            Storage::put($probe, 'ok');
            $readable = Storage::get($probe) === 'ok';
            Storage::delete($probe);

            return $readable
                ? Check::pass('Attachment storage', 'writable')
                : Check::fail('Attachment storage', 'Wrote a probe file and could not read it back.');
        } catch (Throwable $e) {
            return Check::fail('Attachment storage', $e->getMessage());
        }
    }

    private function anthropicKey(): Check
    {
        // Presence only. Whether the key works is `ai:ping`'s job, and that one
        // spends money — a checklist should not.
        return $this->configured('services.anthropic.key')
            ? Check::pass('Anthropic key', 'present (validity: run ai:ping)')
            : Check::fail('Anthropic key', 'Missing: triage and drafting will fail on every ticket.');
    }

    private function webhookSecret(): Check
    {
        return $this->configured('services.inbound_mail.secret')
            ? Check::pass('Inbound webhook secret', 'set')
            : Check::warn('Inbound webhook secret', 'Unset: the email intake route cannot verify signatures.');
    }

    /**
     * A secret counts as set only if it is a non-empty string. Config::string()
     * is no use here: these keys are null until an operator fills them in, and
     * null is exactly the case being checked for.
     */
    private function configured(string $key): bool
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '';
    }

    private function mailer(): Check
    {
        $mailer = Config::string('mail.default');

        return in_array($mailer, ['log', 'array'], true)
            ? Check::fail('Mail transport', "[{$mailer}] never delivers: approved replies would silently go nowhere.")
            : Check::pass('Mail transport', $mailer);
    }

    private function retention(): Check
    {
        $days = Config::integer('triagedesk.retention_days');

        return $days < 1
            ? Check::fail('Retention', "[{$days}] days would purge everything on the next run.")
            : Check::pass('Retention', "{$days} days (published on the privacy page)");
    }

    private function slaPolicies(): Check
    {
        return SlaPolicy::query()->exists()
            ? Check::pass('SLA policies', (string) SlaPolicy::query()->count().' priorities tracked')
            : Check::warn('SLA policies', 'None: no ticket gets a deadline and the SLA panel stays empty.');
    }

    private function categories(): Check
    {
        return Category::query()->where('active', true)->exists()
            ? Check::pass('Categories', (string) Category::query()->where('active', true)->count().' active')
            : Check::fail('Categories', 'No active category: triage has nothing to classify into.');
    }

    private function articles(): Check
    {
        return Article::query()->where('published', true)->exists()
            ? Check::pass('Help centre', (string) Article::query()->where('published', true)->count().' published')
            : Check::warn('Help centre', 'No published article: every draft will come back ungrounded.');
    }

    private function demoMode(): Check
    {
        if (! Config::boolean('triagedesk.demo_mode')) {
            return Check::pass('Demo mode', 'off');
        }

        if (app()->environment('production')) {
            try {
                DemoCredentials::validate();
            } catch (Throwable $e) {
                return Check::fail('Demo mode', $e->getMessage());
            }

            foreach (User::query()->where('role', '!=', UserRole::Guest->value)->get() as $staff) {
                if (Hash::check('password', $staff->password)) {
                    return Check::fail('Demo mode', 'A staff account still uses the published demo password; rotate it before serving.');
                }
            }
        }

        return User::query()->where('role', UserRole::Guest)->exists()
            ? Check::warn('Demo mode', 'ON: guest login is open and demo:reset wipes the database nightly.')
            : Check::fail('Demo mode', 'ON but no guest account exists: the landing page button leads nowhere.');
    }
}
