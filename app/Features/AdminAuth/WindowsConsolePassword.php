<?php

namespace App\Features\AdminAuth;

use RuntimeException;

class WindowsConsolePassword
{
    public function read(string $prompt): string
    {
        $script = base_path('tools/read-console-password.ps1');
        $powershell = (getenv('SystemRoot') ?: 'C:\\Windows').'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
        $process = proc_open([
            $powershell, '-NoLogo', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $script, '-Prompt', $prompt,
        ], [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, base_path());
        if (! is_resource($process)) {
            throw new RuntimeException('Unable to start secure Windows password input.');
        }
        $password = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);
        if ($exit !== 0 || $password === false) {
            throw new RuntimeException('Secure Windows password input was cancelled or unavailable.');
        }

        return $password;
    }
}
