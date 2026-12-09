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
use OCP\Files\Cache\ICacheEntry;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Storage\IStorage;
use OCP\Files\StorageNotAvailableException;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\FullTextSearch\Model\IIndex;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class FilesServiceUnavailableStorageTest extends TestCase {
	private const HOME_STORAGE = 1;
	private const EXTERNAL_STORAGE = 2;

	/**
	 * @return array<string, array{?int, string, bool}> storage of the file in the file cache, state of the external storage, whether the document is kept
	 */
	public static function dataQueuedFileNotFound(): array {
		return [
			'not in file cache anymore' => [null, 'offline', false],
			'external storage offline' => [self::EXTERNAL_STORAGE, 'offline', true],
			'external storage flagged unavailable' => [self::EXTERNAL_STORAGE, 'flagged', true],
			'external storage failed to load' => [self::EXTERNAL_STORAGE, 'missing', true],
			'all storages available' => [self::EXTERNAL_STORAGE, 'available', false],
			'own storage reachable' => [self::HOME_STORAGE, 'offline', false],
		];
	}

	#[DataProvider('dataQueuedFileNotFound')]
	public function testQueuedFileNotFound(?int $fileStorage, string $externalState, bool $kept): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->with(42)->willReturn([]);

		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);
		$rootFolder->method('getMount')->with('/alice/')->willReturn($this->mount(self::HOME_STORAGE, 'available'));
		$rootFolder->method('getMountsIn')->with('/alice/files')->willReturn([$this->mount(self::EXTERNAL_STORAGE, $externalState)]);

		$entry = null;
		if ($fileStorage !== null) {
			$entry = $this->createMock(ICacheEntry::class);
			$entry->method('getStorageId')->willReturn($fileStorage);
		}
		$fileAccess = $this->createMock(IFileAccess::class);
		$fileAccess->method('getByFileId')->with(42)->willReturn($entry);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->with('alice')->willReturn($this->createMock(IUser::class));

		$index = $this->createMock(IIndex::class);
		$index->method('getProviderId')->willReturn('files');
		$index->method('getDocumentId')->willReturn('42');
		$index->method('getOwnerId')->willReturn('alice');

		if ($kept) {
			$index->expects($this->never())->method('setStatus');
			$this->expectException(StorageNotAvailableException::class);
		} else {
			$index->expects($this->once())->method('setStatus')->with(IIndex::INDEX_REMOVE);
		}

		$service = new FilesService(
			$rootFolder,
			$this->createMock(IAppManager::class),
			$this->createMock(IAppConfig::class),
			$userManager,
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
			$this->createMock(IUserMountCache::class),
			$fileAccess,
		);

		self::invokePrivate($service, 'generateDocumentFromIndex', [$index]);
	}

	private function mount(int $storageId, string $state): IMountPoint {
		$mount = $this->createMock(IMountPoint::class);
		$mount->method('getNumericStorageId')->willReturn($storageId);
		if ($state === 'missing') {
			$mount->method('getStorage')->willReturn(null);
			return $mount;
		}

		$storage = $this->createMock(IStorage::class);
		match ($state) {
			'offline' => $storage->method('getAvailability')->willThrowException(new StorageNotAvailableException()),
			'flagged' => $storage->method('getAvailability')->willReturn(['available' => false, 'last_checked' => 0]),
			default => $storage->method('getAvailability')->willReturn(['available' => true, 'last_checked' => 0]),
		};
		$mount->method('getStorage')->willReturn($storage);
		return $mount;
	}
}
