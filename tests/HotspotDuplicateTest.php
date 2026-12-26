<?php

declare(strict_types=1);

namespace Fame1302\Janathan\Tests;

use Fame1302\Janathan\Services\HotspotService;
use Fame1302\Janathan\Services\ProfileMetadataCodec;
use Fame1302\Janathan\Services\ProfileService;
use Fame1302\Janathan\Services\RouterConnectionManager;
use Fame1302\Janathan\Services\RouterRepository;
use Fame1302\Janathan\Services\RouterosClient;
use PHPUnit\Framework\TestCase;

final class HotspotDuplicateTest extends TestCase
{
    public function testDuplicateCopiesSettingsAndSuggestsNextAvailableName(): void
    {
        $client = $this->createMock(RouterosClient::class);
        $client->method('getHotspotUser')->with('*1')->willReturn([
            '.id' => '*1',
            'name' => 'alice',
            'password' => 'secret',
            'profile' => 'default',
            'server' => 'hotspot1',
            'limit-uptime' => '1h',
            'limit-bytes-total' => '1073741824',
            'comment' => 'VIP exp=2026-12-31 23:59:59',
            'disabled' => 'yes',
        ]);
        $client->method('getHotspotUsers')->willReturn([
            ['.id' => '*1', 'name' => 'alice'],
            ['.id' => '*2', 'name' => 'alice-copy'],
            ['.id' => '*3', 'name' => 'alice-copy-2'],
            ['.id' => '*4', 'name' => 'ALICE-COPY-3'],
        ]);
        $client->method('getHotspotProfiles')->willReturn([]);

        $values = $this->service($client)->getUserForDuplicate(1, '*1');

        self::assertSame([
            'name' => 'alice-copy-4',
            'profile' => 'default',
            'server' => 'hotspot1',
            'limit_uptime' => '1h',
            'data_limit' => '1',
            'data_limit_unit' => 'GB',
            'comment' => 'VIP exp=2026-12-31 23:59:59',
            'disabled' => true,
        ], $values);
    }

    public function testDuplicateStripsStaleExpiryForCreationAnchoredProfile(): void
    {
        $codec = new ProfileMetadataCodec();
        $client = $this->createMock(RouterosClient::class);
        $client->method('getHotspotUser')->with('*1')->willReturn([
            '.id' => '*1',
            'name' => 'alice',
            'profile' => '30d',
            'comment' => 'Promo exp=2026-01-01 00:00:00',
        ]);
        $client->method('getHotspotUsers')->willReturn([
            ['.id' => '*1', 'name' => 'alice'],
        ]);
        $client->method('getHotspotProfiles')->willReturn([
            [
                '.id' => '*10',
                'name' => '30d',
                'on-login' => $codec->encode(['validity_days' => 30, 'start_on' => 'user_creation']),
            ],
        ]);

        $values = $this->service($client)->getUserForDuplicate(1, '*1');

        self::assertNotNull($values);
        self::assertSame('alice-copy', $values['name']);
        self::assertSame('Promo', $values['comment']);
        self::assertSame('all', $values['server']);
    }

    public function testCreateReplacesExistingExpiryForCreationAnchoredProfile(): void
    {
        $codec = new ProfileMetadataCodec();
        $client = $this->createMock(RouterosClient::class);
        $client->method('getHotspotProfiles')->willReturn([
            [
                '.id' => '*10',
                'name' => '30d',
                'on-login' => $codec->encode(['validity_days' => 30, 'start_on' => 'user_creation']),
            ],
        ]);
        $captured = null;
        $client->expects($this->once())->method('addHotspotUser')->willReturnCallback(
            static function (array $fields) use (&$captured): void {
                $captured = $fields;
            }
        );

        $this->service($client)->createUser(1, [
            'name' => 'bob',
            'password' => 'secret',
            'profile' => '30d',
            'server' => 'all',
            'limit_uptime' => '',
            'data_limit' => '',
            'data_limit_unit' => 'MB',
            'comment' => 'Promo exp=2026-01-01 00:00:00',
            'disabled' => false,
        ]);

        self::assertIsArray($captured);
        self::assertSame(1, preg_match_all('/exp=\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', $captured['comment']));
        self::assertStringStartsWith('Promo exp=', $captured['comment']);
        self::assertStringNotContainsString('2026-01-01', $captured['comment']);
    }

    public function testDuplicateReturnsNullWhenUserIsMissing(): void
    {
        $client = $this->createMock(RouterosClient::class);
        $client->expects($this->once())->method('getHotspotUser')->with('*missing')->willReturn(null);
        $client->expects($this->never())->method('getHotspotUsers');

        self::assertNull($this->service($client)->getUserForDuplicate(1, '*missing'));
    }

    private function service(RouterosClient $client): HotspotService
    {
        $routers = $this->createMock(RouterRepository::class);
        $routers->method('find')->willReturn(['id' => 1, 'name' => 'Test', 'host' => '127.0.0.1']);
        $connections = $this->createMock(RouterConnectionManager::class);
        $connections->method('get')->with(1)->willReturn($client);

        return new HotspotService(
            $routers,
            $connections,
            new ProfileService($routers, $connections, new ProfileMetadataCodec())
        );
    }
}
