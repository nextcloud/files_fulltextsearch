<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OC\SystemTag\SystemTagManager;
use OC\SystemTag\SystemTagObjectMapper;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCA\Files_FullTextSearch\Service\ExtensionService;
use OCA\Files_FullTextSearch\Service\ExternalFilesService;
use OCA\Files_FullTextSearch\Service\FilesService;
use OCA\Files_FullTextSearch\Service\GroupFoldersService;
use OCA\Files_FullTextSearch\Service\LocalFilesService;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Comments\ICommentsManager;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class FilesServiceUserWithAccessTest extends TestCase {
	public static function dataGetUserWithAccess(): array {
		return [
			'no mounts' => [[], null],
			'user files' => [[['alice', '/alice/files/ext/new.txt']], 'alice'],
			'trash bin only' => [[['alice', '/alice/files_trashbin/files/new.txt.d1']], null],
			'first user with files' => [[['alice', '/alice/files_versions/new.txt.v1'], ['bob', '/bob/files/ext/new.txt']], 'bob'],
		];
	}

	/**
	 * @param list<array{string, string}> $mounts user id and path of each mount containing the file
	 */
	#[DataProvider('dataGetUserWithAccess')]
	public function testGetUserWithAccess(array $mounts, ?string $expected): void {
		$cachedMounts = [];
		foreach ($mounts as [$userId, $path]) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$mount = $this->createMock(ICachedMountFileInfo::class);
			$mount->method('getUser')->willReturn($user);
			$mount->method('getPath')->willReturn($path);
			$cachedMounts[] = $mount;
		}

		$userMountCache = $this->createMock(IUserMountCache::class);
		$userMountCache->method('getMountsForFileId')->with(42)->willReturn($cachedMounts);

		$service = new FilesService(
			$this->createMock(IRootFolder::class),
			$this->createMock(IAppManager::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IUserManager::class),
			$this->createMock(IShareManager::class),
			$this->createMock(IURLGenerator::class),
			$this->createMock(ICommentsManager::class),
			$this->createMock(SystemTagObjectMapper::class),
			$this->createMock(SystemTagManager::class),
			$this->createMock(ConfigService::class),
			$this->createMock(LocalFilesService::class),
			$this->createMock(ExternalFilesService::class),
			$this->createMock(GroupFoldersService::class),
			$this->createMock(ExtensionService::class),
			$this->createMock(IFullTextSearchManager::class),
			$this->createMock(LoggerInterface::class),
			$userMountCache,
			$this->createMock(IFileAccess::class),
		);

		$this->assertSame($expected, $service->getUserWithAccess(42));
	}
}
