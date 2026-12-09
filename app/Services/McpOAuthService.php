<?php

namespace App\Services;

use App\Models\McpApiKey;
use App\Models\McpOAuthClient;
use App\Models\McpOAuthCode;
use App\Models\Sae;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use InvalidArgumentException;

class McpOAuthService
{
    /**
     * Valide les paramètres initiaux de la requête d'autorisation OAuth.
     *
     * @param  array{response_type?: string, client_id?: string, redirect_uri?: string, scope?: string, state?: string}  $params
     * @return array{client: ?McpOAuthClient, redirect_uri: string, scope: string, state: ?string}
     */
    public function validateAuthorizeParams(array $params): array
    {
        $responseType = $params['response_type'] ?? null;
        if ($responseType !== 'code') {
            throw new InvalidArgumentException("Le paramètre response_type doit valoir 'code'. Reçu : '{$responseType}'.");
        }

        $redirectUri = $params['redirect_uri'] ?? null;
        if (empty($redirectUri) || ! filter_var($redirectUri, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('Le paramètre redirect_uri est invalide ou absent.');
        }

        $clientId = $params['client_id'] ?? null;
        $client = null;

        if ($clientId && ! $this->isCimdClientId($clientId)) {
            $client = McpOAuthClient::where('client_id', $clientId)->first();

            if (! $client) {
                throw new InvalidArgumentException('Identifiant client OAuth (client_id) inconnu.');
            }

            if (! $client->allowsRedirectUri($redirectUri)) {
                throw new InvalidArgumentException("L'URL de redirection demandée n'est pas autorisée pour ce client OAuth.");
            }
        }

        return [
            'client' => $client,
            'redirect_uri' => $redirectUri,
            'scope' => $params['scope'] ?? 'mcp:sae',
            'state' => $params['state'] ?? null,
        ];
    }

    /**
     * Enregistre dynamiquement un client OAuth public (RFC 7591 Dynamic Client Registration).
     *
     * @param  array{client_name?: string, redirect_uris?: array<int, string>}  $payload
     */
    public function registerDynamicClient(array $payload): McpOAuthClient
    {
        $redirectUris = $payload['redirect_uris'] ?? null;

        if (! is_array($redirectUris) || $redirectUris === []) {
            throw new InvalidArgumentException('Le champ redirect_uris doit contenir au moins une URL valide.');
        }

        $validatedUris = [];
        foreach ($redirectUris as $uri) {
            if (! is_string($uri) || ! filter_var($uri, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException("URI de redirection invalide dans redirect_uris : '{$uri}'.");
            }
            $validatedUris[] = $uri;
        }

        $clientName = trim((string) ($payload['client_name'] ?? 'Assistant IA (DCR)'));

        return McpOAuthClient::create([
            'sae_id' => null,
            'name' => Str::limit($clientName ?: 'Assistant IA (DCR)', 120, ''),
            'client_id' => 'ha_dcr_'.Str::lower(Str::random(24)),
            'client_secret' => null,
            'redirect_uris' => $validatedUris,
            'is_confidential' => false,
        ]);
    }

    /**
     * Détermine si le client_id correspond à un Client ID Metadata Document (URL HTTPS).
     */
    public function isCimdClientId(string $clientId): bool
    {
        return str_starts_with($clientId, 'https://')
            && filter_var($clientId, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Génère un code d'autorisation unique pour une SAE et un utilisateur validés.
     */
    public function createAuthorizationCode(
        Sae $sae,
        User $user,
        ?McpOAuthClient $client,
        string $redirectUri,
        ?string $scope = 'mcp:sae',
        ?string $codeChallenge = null,
        ?string $codeChallengeMethod = null
    ): string {
        $plainCode = 'ha_auth_'.Str::random(40);
        $codeHash = hash('sha256', $plainCode);

        McpOAuthCode::create([
            'code_hash' => $codeHash,
            'oauth_client_id' => $client?->id,
            'user_id' => $user->id,
            'sae_id' => $sae->id,
            'redirect_uri' => $redirectUri,
            'scope' => $scope ?? 'mcp:sae',
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => $codeChallengeMethod,
            'expires_at' => now()->addMinutes(10),
        ]);

        return $plainCode;
    }

    /**
     * Échange un code d'autorisation contre un token d'accès Bearer durable.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, scope: string, sae: array{id: int, name: string, slug: string}}
     */
    public function exchangeCodeForAccessToken(
        string $code,
        ?string $clientId = null,
        ?string $clientSecret = null,
        ?string $redirectUri = null,
        ?string $codeVerifier = null
    ): array {
        $codeHash = hash('sha256', trim($code));

        /** @var McpOAuthCode|null $authCode */
        $authCode = McpOAuthCode::with(['client', 'user', 'sae'])
            ->where('code_hash', $codeHash)
            ->first();

        if (! $authCode) {
            throw new InvalidArgumentException("Code d'autorisation invalide ou déjà consommé.");
        }

        // Le code d'autorisation est à usage unique : on le supprime immédiatement
        $authCode->delete();

        if ($authCode->isExpired()) {
            throw new InvalidArgumentException("Ce code d'autorisation a expiré.");
        }

        if ($redirectUri && $authCode->redirect_uri !== $redirectUri) {
            throw new InvalidArgumentException("L'URL de redirection ne correspond pas à celle demandée lors de l'autorisation.");
        }

        if (! $authCode->verifyCodeVerifier($codeVerifier)) {
            throw new InvalidArgumentException('Échec de vérification du challenge PKCE (code_verifier).');
        }

        if ($authCode->client) {
            if ($clientId && $authCode->client->client_id !== $clientId) {
                throw new InvalidArgumentException('Identifiant client OAuth non concordant.');
            }

            $requiresSecret = $authCode->client->is_confidential && empty($authCode->code_challenge);
            if (($requiresSecret || ! empty($clientSecret)) && ! $authCode->client->matchesSecret($clientSecret)) {
                throw new InvalidArgumentException('Secret client OAuth invalide.');
            }
        }

        $clientLabel = $authCode->client?->name ?? 'Connecteur IA (Claude / ChatGPT)';
        $tokenResult = McpApiKey::createToken(
            sae: $authCode->sae,
            user: $authCode->user,
            name: "Connecteur IA — {$clientLabel}",
            expiresAt: now()->addYear()
        );

        return $this->buildTokenResponse(
            apiKey: $tokenResult['key'],
            plainAccessToken: $tokenResult['plainTextToken'],
            sae: $authCode->sae,
            scope: $authCode->scope
        );
    }

    /**
     * Renouvelle un jeton d'accès MCP à partir d'un refresh_token chiffré lié à une clé API active.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, scope: string, sae: array{id: int, name: string, slug: string}}
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $trimmedToken = trim($refreshToken);

        if (! str_starts_with($trimmedToken, 'ha_ref_')) {
            throw new InvalidArgumentException('Jeton de rafraîchissement invalide.');
        }

        try {
            $decoded = json_decode(Crypt::decryptString(substr($trimmedToken, 7)), true);
        } catch (DecryptException) {
            throw new InvalidArgumentException('Jeton de rafraîchissement invalide ou corrompu.');
        }

        if (! is_array($decoded) || empty($decoded['key_id']) || empty($decoded['key_hash'])) {
            throw new InvalidArgumentException('Jeton de rafraîchissement malformé.');
        }

        /** @var McpApiKey|null $apiKey */
        $apiKey = McpApiKey::with(['sae', 'user'])
            ->where('id', (int) $decoded['key_id'])
            ->where('key_hash', (string) $decoded['key_hash'])
            ->first();

        if (! $apiKey || ! $apiKey->sae) {
            throw new InvalidArgumentException('Jeton de rafraîchissement révoqué ou introuvable.');
        }

        if (! $apiKey->sae->isAiFeatureEnabled('mcp_server_enabled')) {
            throw new InvalidArgumentException('Les fonctionnalités IA / MCP sont désactivées pour cette structure.');
        }

        $newPlainToken = 'ha_mcp_live_'.Str::random(40);
        $apiKey->update([
            'key_hash' => hash('sha256', $newPlainToken),
            'key_prefix' => substr($newPlainToken, 0, 16).'...',
            'expires_at' => now()->addYear(),
        ]);

        $scope = is_string($decoded['scope'] ?? null) ? $decoded['scope'] : 'mcp:sae';

        return $this->buildTokenResponse(
            apiKey: $apiKey,
            plainAccessToken: $newPlainToken,
            sae: $apiKey->sae,
            scope: $scope
        );
    }

    /**
     * Construit la réponse OAuth standardisée incluant access_token et refresh_token.
     *
     * @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int, scope: string, sae: array{id: int, name: string, slug: string}}
     */
    protected function buildTokenResponse(McpApiKey $apiKey, string $plainAccessToken, Sae $sae, string $scope): array
    {
        $refreshPayload = json_encode([
            'key_id' => $apiKey->id,
            'key_hash' => $apiKey->key_hash,
            'scope' => $scope,
        ], JSON_THROW_ON_ERROR);

        return [
            'access_token' => $plainAccessToken,
            'refresh_token' => 'ha_ref_'.Crypt::encryptString($refreshPayload),
            'token_type' => 'Bearer',
            'expires_in' => 31536000,
            'scope' => $scope,
            'sae' => [
                'id' => $sae->id,
                'name' => $sae->name,
                'slug' => $sae->slug,
            ],
        ];
    }
}
