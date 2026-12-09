<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OCA\Files_FullTextSearch\ConfigLexicon;
use OCA\Files_FullTextSearch\Model\FilesDocument;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCA\Files_FullTextSearch\Service\ExtensionService;
use OCA\Files_FullTextSearch\Service\ExternalFilesService;
use OCA\Files_FullTextSearch\Service\FilesService;
use OCA\Files_FullTextSearch\Service\GroupFoldersService;
use OCA\Files_FullTextSearch\Service\LocalFilesService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Comments\ICommentsManager;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\IRootFolder;
use OCP\Files\ISetupManager;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Server;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;
use Test\TestCase;
use Test\Traits\UserTrait;

#[Group('DB')]
class FilesServiceMissingFileTest extends TestCase {
	use UserTrait;

	private const USER = 'ffts_missing_user';

	private IRootFolder $rootFolder;
	private FilesService $service;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->createUser(self::USER, 'test');
		$this->rootFolder = Server::get(IRootFolder::class);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAppValueInt')
			->willReturnCallback(static fn (string $key): int => match ($key) {
				ConfigLexicon::FILES_CHUNK_SIZE => FilesService::CHUNK_TREE_SIZE,
				default => 0,
			});

		$this->service = new FilesService(
			$this->rootFolder,
			$appConfig,
			Server::get(IUserManager::class),
			$this->createMock(IURLGenerator::class),
			$this->createMock(ICommentsManager::class),
			$this->createMock(ISystemTagObjectMapper::class),
			$this->createMock(ISystemTagManager::class),
			$this->createMock(ConfigService::class),
			Server::get(LocalFilesService::class),
			$this->createMock(ExternalFilesService::class),
			$this->createMock(GroupFoldersService::class),
			$this->createMock(ExtensionService::class),
			$this->createMock(IFullTextSearchManager::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IUserMountCache::class),
			$this->createMock(IFileAccess::class),
		);
	}

	#[\Override]
	protected function tearDown(): void {
		Server::get(ISetupManager::class)->tearDown();
		parent::tearDown();
	}

	public function testFileMissingFromStorageIsSkipped(): void {
		$folder = $this->rootFolder->getUserFolder(self::USER)->newFolder('ffts_missing');
		$folder->newFile('kept.txt', 'content');
		$missing = $folder->newFile('missing.txt', 'content');

		// delete the file on disk only, so the file cache still lists it
		unlink($missing->getStorage()->getLocalFile($missing->getInternalPath()));
		$this->assertFalse($missing->stat());

		$paths = array_map(
			static fn (FilesDocument $document): string => $document->getPath(),
			$this->service->getFilesFromUser(self::USER, '/ffts_missing')
		);

		$this->assertContains('ffts_missing/kept.txt', $paths);
		$this->assertNotContains('ffts_missing/missing.txt', $paths);
	}
}
