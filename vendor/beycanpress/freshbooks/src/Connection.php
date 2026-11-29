<?php

declare(strict_types=1);

namespace BeycanPress\FreshBooks;

use BeycanPress\FreshBooks\Model\Client;
use BeycanPress\FreshBooks\Model\Invoice;
use BeycanPress\FreshBooks\Model\Account;
use BeycanPress\FreshBooks\Model\Payment;
use BeycanPress\FreshBooks\Model\Expense;

class Connection
{
    /**
     * @var string
     */
    private string $appId;

    /**
     * @var string
     */
    private string $appSecret;

    /**
     * @var string
     */
    private string $redirectUri;

    /**
     * @var string
     */
    private string $accessToken;

    /**
     * @var string
     */
    private string $refreshToken;

    /**
     * @var string
     */
    private string $apiUrl = 'https://api.freshbooks.com/';

    /**
     * @var string
     */
    private string $authUrl = 'https://auth.freshbooks.com/';

    /**
     * @var TokenStore
     */
    private TokenStore $tokenStore;

    /**
     * @var array<string,mixed>
     */
    private array $payload = [];

    /**
     * @var HttpClient
     */
    private HttpClient $httpClient;

    /**
     * @var object|null
     */
    private ?object $profile = null;

    /**
     * @var Account
     */
    private Account $account;

    /**
     * @var array<string,object>
     */
    private array $accounts = [];

    /**
     * @see https://www.freshbooks.com/api/errors
     *
     * @var array<string>
     */
    private array $errors = [];

    /**
     * @param string $appId
     * @param string $appSecret
     * @param string $redirectUri
     * @param TokenStore $tokenStore Where the OAuth tokens are kept; never a file under this package.
     */
    public function __construct(string $appId, string $appSecret, string $redirectUri, TokenStore $tokenStore)
    {
        $this->appId = $appId;
        $this->appSecret = $appSecret;
        $this->redirectUri = $redirectUri;
        $this->httpClient = new HttpClient();

        $this->payload = [
            'client_id' => $this->appId,
            'client_secret' => $this->appSecret,
            'redirect_uri' => $this->redirectUri,
        ];

        $this->tokenStore = $tokenStore;
        $tokens = $this->getTokenData();

        if ($tokens) {
            $this->setTokens($tokens);
        }
    }

    /**
     * @return bool
     */
    public function hasTokens(): bool
    {
        return null !== $this->getTokenData();
    }

    /**
     * @return void
     */
    public function deleteTokens(): void
    {
        $this->tokenStore->delete();
    }

    /**
     * @return object|null
     */
    public function getTokenData(): ?object
    {
        return $this->tokenStore->get();
    }

    /**
     * @param bool $direct
     * @return void
     */
    public function refreshAuthentication(bool $direct = false): void
    {
        if ($this->refreshToken) {
            if (!$direct && !$this->getExpireStatus()) {
                return;
            }
            $this->getAccessTokenByRefreshToken($this->refreshToken);
        } else {
            throw new \Exception('Refresh token not found.');
        }
    }

    /**
     * @return boolean
     */
    public function getExpireStatus(): bool
    {
        $tokenData = $this->getTokenData();

        if (!$tokenData) {
            throw new \Exception('Token not found.');
        }

        $expireTime = time() - (int) $tokenData->expires_in;
        return ($expireTime + 600) > (int) ($tokenData->saved_at ?? 0);
    }

    /**
     * @param string|null $id
     * @return Connection
     */
    public function setAccount(?string $id = null): Connection
    {
        if (isset($this->getAccounts()[$id])) {
            $this->account = new Account($this->accounts[$id]);
        } else {
            $this->account = new Account($this->getFirstAccount());
        }

        $this->httpClient->setBaseUrl($this->apiUrl . $this->account->getAccountUrl());
        return $this;
    }

    /**
     * @return Account
     */
    public function getAccount(): Account
    {
        return $this->account;
    }

    /**
     * @param array<mixed> $params
     * @return Connection
     */
    private function addPayloadParams(array $params): Connection
    {
        $this->payload = array_merge($this->payload, $params);
        return $this;
    }

    /**
     * @param string $path
     * @return string
     */
    public function createApiUrl(string $path): string
    {
        return $this->apiUrl . $path;
    }

    /**
     * @param string $path
     * @return string
     */
    public function createAuthUrl(string $path): string
    {
        return $this->authUrl . $path;
    }

    /**
     * The authorize URL goes through the browser (page source, history, request logs), so it never
     * carries the client secret: only the back-channel token request sends it.
     *
     * @param array<string> $scopes
     * @param string|null $state Sent back by FreshBooks to the redirect URI unchanged. Make it random,
     *                           bind it to the user who starts the flow and check it in the callback.
     * @return string
     */
    public function getAuthRequestUrl(array $scopes = [], ?string $state = null): string
    {
        $params = [
            'client_id' => $this->appId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
        ];

        if (!empty($scopes)) {
            $params['scope'] = implode(' ', $scopes);
        }

        if (null !== $state) {
            $params['state'] = $state;
        }

        return $this->createAuthUrl('oauth/authorize?') . http_build_query($params);
    }

    /**
     * @param string $code
     * @param string $codeType
     * @param string $grandType
     * @return object
     */
    public function getToken(string $code, string $codeType = 'code', string $grandType = 'authorization_code'): object
    {
        $this->addPayloadParams([
            'grant_type' => $grandType,
            $codeType => $code,
        ]);

        $this->httpClient->deleteHeader('Content-Type')->deleteHeader('Authorization');
        $res = $this->checkError($this->httpClient->post($this->apiUrl . 'auth/oauth/token', $this->payload));

        // when it was saved, for getExpireStatus()
        $res->saved_at = time();
        $this->tokenStore->set($res);

        return $res;
    }

    /**
     * @param object $tokens
     * @return string
     */
    private function setTokens(object $tokens): string
    {
        $this->accessToken = $tokens->access_token;
        $this->refreshToken = $tokens->refresh_token;
        $this->httpClient->addHeader('Content-Type', 'application/json');
        $this->httpClient->addHeader('Authorization', 'Bearer ' . $this->accessToken);
        return $this->accessToken;
    }


    /**
     * @param string $code
     * @return string
     */
    public function getAccessTokenByAuthCode(string $code): string
    {
        return $this->setTokens($this->getToken($code));
    }


    /**
     * @param string $refreshToken
     * @return string
     */
    public function getAccessTokenByRefreshToken(string $refreshToken): string
    {
        return $this->setTokens($this->getToken($refreshToken, 'refresh_token', 'refresh_token'));
    }

    /**
     * @return object
     */
    public function revokeAccessToken(): object
    {
        $this->addPayloadParams(['token' => $this->refreshToken]);
        $this->httpClient->deleteHeader('Content-Type')->deleteHeader('Authorization');
        return $this->checkError($this->httpClient->post($this->apiUrl . 'auth/oauth/revoke', $this->payload));
    }

    /**
     * @return object
     */
    public function getProfile(): object
    {
        if ($this->profile) {
            return $this->profile;
        }
        return $this->profile = $this->checkError($this->httpClient->get($this->apiUrl . 'auth/api/v1/users/me'));
    }

    /**
     * @return array<object>
     */
    public function getBusinessMemberships(): array
    {
        return $this->getProfile()->business_memberships;
    }

    /**
     * @return object
     */
    public function getFirstAccount(): object
    {
        return $this->getBusinessMemberships()[0]->business;
    }

    /**
     * @return array<object>
     */
    public function getAccounts(): array
    {
        if ($this->accounts) {
            return $this->accounts;
        }
        $memberships = $this->getBusinessMemberships();
        $memberships = array_column($memberships, 'business');
        foreach ($memberships as $membership) {
            $this->accounts[$membership->account_id] = (object) [
                'account_id' => $membership->account_id,
                'name' => $membership->name
            ];
        }
        return $this->accounts;
    }

    /**
     * @param string $name
     * @param array<mixed> $arguments
     * @return mixed
     */
    public function __call(string $name, array $arguments): mixed
    {
        if (in_array(strtoupper($name), $this->httpClient->getMethods())) {
            if (!$this->account) {
                throw new \Exception('Account not set!');
            }

            return $this->checkError($this->httpClient->$name(...$arguments));
        } else {
            throw new \Exception('Method not found: ' . $name . '()');
        }
    }

    /**
     * @param mixed $res
     * @return mixed
     */
    private function checkError(mixed $res): mixed
    {
        if (isset($res->error) || isset($res->error_type) || isset($res->message) || isset($res->errors)) {
            if (isset($res->error) && 'unauthenticated' == $res->error) {
                throw new \Exception('Unauthenticated, you need to get access token by auth code first!');
            } else {
                throw new \Exception($res->error_description ?? $res->message);
            }
        } else {
            if (is_bool($res)) {
                throw new \Exception('Something went wrong!');
            } elseif (is_string($res) && $res) {
                throw new \Exception($res);
            }

            if (isset($res->response)) {
                if (isset($res->response->errors)) {
                    throw new \Exception($res->response->errors[0]->message);
                }

                if (isset($res->response->result)) {
                    return $res->response->result;
                } else {
                    return $res->response;
                }
            }

            return $res;
        }
    }

    /**
     * @return Client
     */
    public function client(): Client
    {
        return new Client($this);
    }

    /**
     * @return Invoice
     */
    public function invoice(): Invoice
    {
        return new Invoice($this);
    }

    /**
     * @return Payment
     */
    public function payment(): Payment
    {
        return new Payment($this);
    }

    /**
     * @return Expense
     */
    public function expense(): Expense
    {
        return new Expense($this);
    }
}
