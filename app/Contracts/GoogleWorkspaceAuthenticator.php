<?php

namespace App\Contracts;

interface GoogleWorkspaceAuthenticator
{
    /**
     * @return array{pending: array<string, mixed>, redirect_url: string}
     */
    public function begin(): array;

    /**
     * @param  array<string, mixed>  $pending
     * @return array{sub: string, email: string}
     */
    public function complete(string $code, string $state, array $pending): array;
}
