<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Gdpr\Anonymizer;
use Illuminate\Console\Command;

/**
 * Honours an erasure request for one customer (NFR-4).
 *
 * Deliberately a console command and not a screen: erasure is irreversible and
 * is answered by whoever handles the request, not by an agent who happens to be
 * looking at a ticket.
 */
final class AnonymizeRequester extends Command
{
    protected $signature = 'gdpr:anonymize {email : The requester address to erase} {--force : Skip the confirmation}';

    protected $description = 'Erase a requester\'s personal data while keeping the statistics (NFR-4).';

    public function handle(Anonymizer $anonymizer): int
    {
        $email = (string) $this->argument('email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error("[{$email}] is not an email address.");

            return self::FAILURE;
        }

        // A staff account is a different data subject with a different process
        // (they have a login, sessions and an authorship trail). Refusing is
        // more honest than half-erasing them.
        if (User::query()->where('email', $email)->exists()) {
            $this->components->error("[{$email}] belongs to a user account, not a requester. Erase the account separately.");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Permanently erase everything {$email} wrote?")) {
            return self::FAILURE;
        }

        $result = $anonymizer->erase($email);

        if ($result['tickets'] === 0) {
            $this->components->warn("No ticket was opened by [{$email}]; nothing to erase.");

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'Erased %d ticket(s), %d message(s) and %d file(s). The requester is now %s.',
            $result['tickets'],
            $result['messages'],
            $result['files'],
            $result['pseudonym'],
        ));

        return self::SUCCESS;
    }
}
