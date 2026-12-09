<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Listeners;

use OC\AppFramework\Bootstrap\Coordinator;
use OCA\Files_FullTextSearch\Listeners\FileCacheChanged;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCA\Files_FullTextSearch\Service\FilesService;
use OCP\Files\Cache\CacheEntryInsertedEvent;
use OCP\Files\Cache\CacheEntryRemovedEvent;
use OCP\Files\Cache\CacheEntryUpdatedEvent;
use OCP\Files\Cache\ICache;
use OCP\Files\Cache\ICacheEntry;
use OCP\Files\FileInfo;
use OCP\Files\IHomeStorage;
use OCP\Files\Storage\IStorage;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\FullTextSearch\Model\IIndex;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class FileCacheChangedTest extends TestCase {
	private const FILE_ID = 42;

	private IFullTextSearchManager&MockObject $fullTextSearchManager;
	private FilesService&MockObject $filesService;
	private ICache&MockObject $cache;
	private FileCacheChanged $listener;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->fullTextSearchManager = $this->createMock(IFullTextSearchManager::class);
		$this->fullTextSearchManager->method('isAvailable')->willReturn(true);
		$this->filesService = $this->createMock(FilesService::class);
		$this->cache = $this->createMock(ICache::class);

		$this->listener = new FileCacheChanged(
			$this->createMock(Coordinator::class),
			$this->createMock(IUserSession::class),
			$this->fullTextSearchManager,
			$this->filesService,
			$this->createMock(ConfigService::class),
			$this->createMock(LoggerInterface::class),
		);
	}

	private function storage(bool $home = false): IStorage&MockObject {
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')
			->willReturnCallback(static fn (string $class): bool => $home && $class === IHomeStorage::class);
		$storage->method('getCache')->willReturn($this->cache);
		return $storage;
	}

	private function userWithAccess(?string $userId): void {
		$this->filesService->method('getUserWithAccess')->with(self::FILE_ID)->willReturn($userId);
	}

	private function cacheEntry(string $mimeType): void {
		$entry = $this->createMock(ICacheEntry::class);
		$entry->method('getMimeType')->willReturn($mimeType);
		$this->cache->method('get')->with(self::FILE_ID)->willReturn($entry);
	}

	public function testInsertedFileIsQueuedForUserWithAccess(): void {
		$this->userWithAccess('alice');

		$this->fullTextSearchManager->expects($this->once())
			->method('createIndex')
			->with('files', (string)self::FILE_ID, 'alice', IIndex::INDEX_FULL);

		$this->listener->handle(new CacheEntryInsertedEvent($this->storage(), 'new.txt', self::FILE_ID, 1));
	}

	public function testUpdatedFileIsQueued(): void {
		$this->cacheEntry('text/plain');
		$this->userWithAccess('alice');

		$this->fullTextSearchManager->expects($this->once())
			->method('createIndex')
			->with('files', (string)self::FILE_ID, 'alice', IIndex::INDEX_FULL);

		$this->listener->handle(new CacheEntryUpdatedEvent($this->storage(), 'new.txt', self::FILE_ID, 1));
	}

	public function testUpdatedFolderIsIgnored(): void {
		$this->cacheEntry(FileInfo::MIMETYPE_FOLDER);

		$this->fullTextSearchManager->expects($this->never())->method('createIndex');

		$this->listener->handle(new CacheEntryUpdatedEvent($this->storage(), 'folder', self::FILE_ID, 1));
	}

	public function testRemovedFileIsMarkedForRemoval(): void {
		$this->fullTextSearchManager->expects($this->once())
			->method('updateIndexStatus')
			->with('files', (string)self::FILE_ID, IIndex::INDEX_REMOVE, true);

		$this->listener->handle(new CacheEntryRemovedEvent($this->storage(), 'new.txt', self::FILE_ID, 1));
	}

	public function testHomeStorageIsIgnored(): void {
		$this->filesService->expects($this->never())->method('getUserWithAccess');
		$this->fullTextSearchManager->expects($this->never())->method('isAvailable');
		$this->fullTextSearchManager->expects($this->never())->method('createIndex');

		$this->listener->handle(new CacheEntryInsertedEvent($this->storage(true), 'files/new.txt', self::FILE_ID, 1));
	}

	public function testAppDataIsIgnored(): void {
		$this->fullTextSearchManager->expects($this->never())->method('isAvailable');
		$this->fullTextSearchManager->expects($this->never())->method('updateIndexStatus');

		$this->listener->handle(new CacheEntryRemovedEvent($this->storage(), 'appdata_oc123/preview/1.png', self::FILE_ID, 1));
	}

	public function testFileWithoutUserIsIgnored(): void {
		$this->userWithAccess(null);

		$this->fullTextSearchManager->expects($this->never())->method('createIndex');

		$this->listener->handle(new CacheEntryInsertedEvent($this->storage(), 'new.txt', self::FILE_ID, 1));
	}
}
