<?php

namespace App\Console\Commands;

use App\Modules\Core\Services\ProcessHeartbeat;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Verificação de prontidão para produção (itens de docs/VETORFLEX-CHECKLIST-PRODUCAO.md que podem ser conferidos pelo
 * próprio sistema). Não altera nada e nunca exibe segredos. Sai com código 1 se algum item obrigatório falhar.
 */
#[Signature('vetorflex:production-check')]
#[Description('Confere configuração, banco, Redis, filas, e-mail e sessão antes da publicação')]
class ProductionCheck extends Command
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    private bool $failed = false;

    public function handle(): int
    {
        $this->check('Ambiente', app()->isProduction(), 'APP_ENV=production', 'APP_ENV='.app()->environment());
        $this->check('Depuração desligada', ! config('app.debug'), 'APP_DEBUG=false', 'APP_DEBUG=true expõe detalhes internos');
        $this->check('APP_KEY definida', filled(config('app.key')), 'definida (guarde uma cópia em cofre)', 'ausente');
        $this->check('APP_URL com HTTPS', Str::startsWith((string) config('app.url'), 'https://'), (string) config('app.url'), (string) config('app.url'));

        try {
            $version = (string) (DB::selectOne('select version() as v')->v ?? '');
            $isMysql84 = ! Str::contains(Str::lower($version), 'mariadb') && version_compare(Str::before($version, '-'), '8.4.0', '>=');
            $this->check('Banco MySQL 8.4', DB::connection()->getDriverName() === 'mysql' && $isMysql84, $version, $version.' (esperado MySQL 8.4)', required: false);
            $pending = $this->pendingMigrations();
            $this->check('Migrations aplicadas', $pending === 0, 'nenhuma pendente', "{$pending} pendente(s): rode após o backup");
        } catch (Throwable $exception) {
            $this->check('Conexão com o banco', false, '', Str::limit($exception->getMessage(), 120));
        }

        try {
            Redis::connection()->ping();
            $this->check('Redis', true, 'respondendo', '');
        } catch (Throwable $exception) {
            $this->check('Redis', false, '', Str::limit($exception->getMessage(), 120));
        }

        $queue = (string) config('queue.default');
        $this->check('Fila assíncrona', ! in_array($queue, ['sync', 'null'], true), $queue.' (mantenha o worker ativo)', $queue.': e-mails e integrações ficariam no processo web');
        $this->check('Cache compartilhado', ! in_array(config('cache.default'), ['array', 'file'], true), (string) config('cache.default'), (string) config('cache.default'), required: false);

        // Sinais gravados pelo agendador e pelo worker; logo após a primeira subida podem levar alguns minutos.
        $heartbeat = app(ProcessHeartbeat::class);
        foreach ([ProcessHeartbeat::SCHEDULER => 'Agendador (schedule:work)', ProcessHeartbeat::QUEUE => 'Worker da fila (queue:work)'] as $process => $label) {
            $status = $heartbeat->status($process);
            $this->check($label, $status['healthy'], "último sinal há {$status['minutes']} min", $status['minutes'] === null ? 'nenhum sinal: processo não iniciado' : "último sinal há {$status['minutes']} min: processo parado?", required: false);
        }

        $from = (string) config('mail.from.address');
        $this->check('E-mail: transporte', config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host')), 'smtp '.config('mail.mailers.smtp.host'), 'MAIL_MAILER='.config('mail.default').': boas-vindas, convites, avisos e recuperação de senha não chegam');
        $this->check('E-mail: remetente', $from !== '' && ! Str::endsWith($from, ['.local', '.test', 'example.com']), $from, ($from ?: 'vazio').' (configure MAIL_FROM_ADDRESS com o domínio da ABrasilSistemas)');

        $this->check('Cookie de sessão seguro', (bool) config('session.secure'), 'SESSION_SECURE_COOKIE=true', 'cookies também em HTTP');
        $this->check('Sessão criptografada', (bool) config('session.encrypt'), 'SESSION_ENCRYPT=true', 'SESSION_ENCRYPT=false', required: false);
        $this->check('Armazenamento gravável', is_writable(storage_path('app')) && is_writable(storage_path('framework')), 'storage/app e storage/framework', 'sem permissão de escrita');
        $this->check('Contato comercial', filled(config('commercial.contact.email')), (string) config('commercial.contact.email'), 'COMMERCIAL_CONTACT_EMAIL vazio (só o formulário aparece)', required: false);

        $this->table(['Item', 'Situação', 'Detalhe'], $this->rows);
        $this->line('Itens fora do alcance deste comando (DNS, HTTPS, backups, homologações): docs/VETORFLEX-CHECKLIST-PRODUCAO.md.');

        if ($this->failed) {
            $this->error('Há itens obrigatórios pendentes.');

            return self::FAILURE;
        }

        $this->info('Itens obrigatórios conferidos.');

        return self::SUCCESS;
    }

    private function check(string $item, bool $ok, string $okDetail, string $failDetail, bool $required = true): void
    {
        if (! $ok && $required) {
            $this->failed = true;
        }

        $this->rows[] = [$item, $ok ? 'OK' : ($required ? 'FALHA' : 'ATENÇÃO'), $ok ? $okDetail : $failDetail];
    }

    private function pendingMigrations(): int
    {
        $ran = DB::table('migrations')->pluck('migration')->all();
        $files = array_map(fn (string $path): string => basename($path, '.php'), glob(database_path('migrations/*.php')) ?: []);

        return count(array_diff($files, $ran));
    }
}
