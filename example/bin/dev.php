<?php

$command = [
    'docker',
    'compose',
    '-f',
    dirname(__DIR__).'/docker-compose.yml',
    'up',
    '--build',
];

$process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);

if (! is_resource($process)) {
    fwrite(STDERR, "Unable to start Docker Compose.\n");
    exit(1);
}

exit(proc_close($process));
