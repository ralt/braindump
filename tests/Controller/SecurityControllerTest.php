<?php

namespace App\Tests\Controller;

use App\Model\User;
use App\Tests\DatabaseTestCase;

class SecurityControllerTest extends DatabaseTestCase
{
    public function testLoginPageRenders(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    public function testLoginWithValidCredentials(): void
    {
        $client = static::createClient();

        $user = $this->fixtures()->user(email: 'login@example.com', name: 'Login User');

        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => 'login@example.com',
            '_password' => 'password',
        ]);

        $this->assertResponseRedirects('/');
    }

    public function testLoginWithInvalidCredentials(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        $client->submitForm('Sign in', [
            '_username' => 'nobody@example.com',
            '_password' => 'wrong',
        ]);

        $this->assertResponseRedirects('/login');
    }
}
