<?php

/** Author: LIM SHEREEN (2509846) | Windows-compatible M2 development startup, with owned provider listeners. */

namespace App\Console\Commands;

use App\Services\Integration\AttendChainApiProxy;
use Illuminate\Console\Command;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

class ServeAttendanceApplication extends Command
{
    protected $signature = 'attendance:serve {--host=127.0.0.1 : Loopback application host} {--port=8000 : Application port}';

    protected $description = 'Start the application and M2 HTTP provider connectivity together; no scheduler or queue workers.';

    public function handle(AttendChainApiProxy $proxy): int
    {
        $host = (string) $this->option('host');
        $port = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || $port === false) {
            $this->error('A loopback host and valid port are required.');

            return self::FAILURE;
        }
        if (! config('attendance.policy_http_enabled') || ! config('attendance.leave_http_enabled')) {
            $this->error('An M2 HTTP override disables consumption. Remove the obsolete M2_POLICY_HTTP_ENABLED/M2_LEAVE_HTTP_ENABLED=false override.');

            return self::FAILURE;
        }
        $processes = [];
        try {
            $listeners = [];
            foreach (['analytics', 'leave'] as $module) {
                $base = (string) config('attendchain.integration.modules.'.$module.'.base_url');
                $proxy->assertAllowedUrl($base);
                $parts = parse_url($base);
                if (($parts['scheme'] ?? '') !== 'http'
                    || ! in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) {
                    // Configured remote/concurrent providers remain externally hosted.
                    continue;
                }
                if (! empty($parts['path']) && $parts['path'] !== '/') {
                    throw new RuntimeException('Local provider URLs must select the application root.');
                }
                $providerPort = $parts['port'] ?? 80;
                if ($providerPort === $port) {
                    throw new RuntimeException('The provider must use a different port from the single-worker application server.');
                }
                $listeners[$providerPort] = [$parts['host'], $providerPort];
            }
            foreach ($listeners as [$providerHost, $providerPort]) {
                $this->start($processes, $providerHost, $providerPort,
                    ['M2_POLICY_HTTP_ENABLED' => 'false', 'M2_LEAVE_HTTP_ENABLED' => 'false']);
                $this->line('M2 provider listener ready on port '.$providerPort.'.');
            }
            $this->start($processes, $host, $port, []);
            $this->info('AttendChain ready at http://'.$host.':'.$port.'; M2 HTTP consumption enabled.');
            while (true) {
                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        throw new RuntimeException('An application/provider listener stopped. All owned listeners will stop safely.');
                    }
                    $output = $process->getIncrementalErrorOutput().$process->getIncrementalOutput();
                    if ($output !== '') {
                        $this->output->write($output, false, OutputInterface::OUTPUT_RAW);
                    }
                }
                usleep(100000);
            }
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            foreach (array_reverse($processes) as $process) {
                $process->stop(2);
            }
        }
    }

    private function start(array &$processes, string $host, int $port, array $environment): void
    {
        $address = $host === '::1' ? '[::1]' : $host;
        $probe = @fsockopen($address, $port, $errno, $error, 0.1);
        if (is_resource($probe)) {
            fclose($probe);
            throw new RuntimeException('Port '.$port.' is already in use; no existing process was stopped.');
        }
        $environment['PHP_CLI_SERVER_WORKERS'] = '1';
        $process = new Process([PHP_BINARY, '-S', $address.':'.$port,
            base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            public_path(), $environment);
        $process->setTimeout(null);
        $processes[] = $process;
        $process->start();
        for ($i = 0; $i < 50; $i++) {
            if (! $process->isRunning()) {
                break;
            }
            $probe = @fsockopen($address, $port, $errno, $error, 0.1);
            if (is_resource($probe)) {
                fclose($probe);

                return;
            }
            usleep(100000);
        }
        throw new RuntimeException('Unable to start listener on port '.$port.'.');
    }
}
