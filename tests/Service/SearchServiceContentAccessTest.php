<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OC\FullTextSearch\Model\IndexDocument;
use OCA\Files_FullTextSearch\Provider\FilesProvider;
use OCA\Files_FullTextSearch\Service\SearchService;
use OCA\Files_Sharing\MountProvider;
use OCP\Constants;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\IRootFolder;
use OCP\Files\ISetupManager;
use OCP\Files\Node;
use OCP\FullTextSearch\Model\IIndexDocument;
use OCP\FullTextSearch\Model\ISearchRequest;
use OCP\FullTextSearch\Model\ISearchResult;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\Server;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Test\TestCase;
use Test\Traits\UserTrait;

#[Group('DB')]
class SearchServiceContentAccessTest extends TestCase {
	use UserTrait;

	private const OWNER = 'ffts_content_owner';
	private const RECIPIENT = 'ffts_content_recipient';

	private IRootFolder $rootFolder;
	private IShareManager $shareManager;
	private IAppConfig $appConfig;
	/** @var list<IShare> */
	private array $shares = [];

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		// Test\TestCase::tearDownAfterClass() can leave the files_sharing mount provider unregistered
		Server::get(IMountProviderCollection::class)->registerProvider(Server::get(MountProvider::class));

		$this->createUser(self::OWNER, 'test');
		$this->createUser(self::RECIPIENT, 'test');
		$this->rootFolder = Server::get(IRootFolder::class);
		$this->shareManager = Server::get(IShareManager::class);
		$this->appConfig = Server::get(IAppConfig::class);
	}

	#[\Override]
	protected function tearDown(): void {
		foreach ($this->shares as $share) {
			$this->shareManager->deleteShare($share);
		}
		$this->appConfig->deleteKey('core', 'shareapi_allow_view_without_download');
		Server::get(ISetupManager::class)->tearDown();
		parent::tearDown();
	}

	public static function dataShareDownload(): array {
		return [
			'download allowed' => [true, false, true],
			'download disabled, viewing allowed' => [false, true, true],
			'download disabled, viewing disabled' => [false, false, false],
		];
	}

	#[DataProvider('dataShareDownload')]
	public function testSharedFile(bool $download, bool $allowViewWithoutDownload, bool $expectedVisible): void {
		$this->appConfig->setValueBool('core', 'shareapi_allow_view_without_download', $allowViewWithoutDownload);
		$folder = $this->rootFolder->getUserFolder(self::OWNER)->newFolder('ffts_content');
		$file = $folder->newFile('secret.txt', 'secret content');
		$this->share($folder, $download);

		$this->assertSame($expectedVisible ? [(string)$file->getId()] : [], $this->search(self::RECIPIENT, $file->getId()));
	}

	public function testOwnerAlwaysSeesFile(): void {
		$this->appConfig->setValueBool('core', 'shareapi_allow_view_without_download', false);
		$folder = $this->rootFolder->getUserFolder(self::OWNER)->newFolder('ffts_content');
		$file = $folder->newFile('secret.txt', 'secret content');
		$this->share($folder, false);

		$this->assertSame([(string)$file->getId()], $this->search(self::OWNER, $file->getId()));
	}

	public function testSharedFolderStaysVisible(): void {
		$this->appConfig->setValueBool('core', 'shareapi_allow_view_without_download', false);
		$folder = $this->rootFolder->getUserFolder(self::OWNER)->newFolder('ffts_content');
		$subFolder = $folder->newFolder('sub');
		$this->share($folder, false);

		$this->assertSame([(string)$subFolder->getId()], $this->search(self::RECIPIENT, $subFolder->getId()));
	}

	public function testFileVisibleThroughAnyShareWithContentAccess(): void {
		$this->appConfig->setValueBool('core', 'shareapi_allow_view_without_download', false);
		$folder = $this->rootFolder->getUserFolder(self::OWNER)->newFolder('ffts_content');
		$file = $folder->newFile('secret.txt', 'secret content');
		$this->share($folder, false);
		$this->share($file, true);

		$this->assertSame([(string)$file->getId()], $this->search(self::RECIPIENT, $file->getId()));
	}

	private function share(Node $node, bool $download): void {
		$setupManager = Server::get(ISetupManager::class);
		$setupManager->tearDown();
		$setupManager->setupForUser(Server::get(IUserManager::class)->get(self::OWNER));

		$share = $this->shareManager->newShare();
		$share->setNode($node)
			->setShareType(IShare::TYPE_USER)
			->setSharedWith(self::RECIPIENT)
			->setSharedBy(self::OWNER)
			->setPermissions(Constants::PERMISSION_READ);
		$share->setAttributes($share->newAttributes()->setAttribute('permissions', 'download', $download));
		$this->shares[] = $this->shareManager->createShare($share);
	}

	/**
	 * @return list<string> ids of the documents kept in the search result
	 */
	private function search(string $userId, int $fileId): array {
		Server::get(ISetupManager::class)->tearDown();

		$document = new IndexDocument(FilesProvider::FILES_PROVIDER_ID, (string)$fileId);
		$document->addExcerpt('content', 'secret content');

		$request = $this->createMock(ISearchRequest::class);
		$request->method('getAuthor')->willReturn($userId);

		$kept = null;
		$result = $this->createMock(ISearchResult::class);
		$result->method('getRequest')->willReturn($request);
		$result->method('getDocuments')->willReturn([$document]);
		$result->method('setDocuments')->willReturnCallback(function (array $documents) use (&$kept, $result) {
			$kept = $documents;
			return $result;
		});

		Server::get(SearchService::class)->improveSearchResult($result);

		$this->assertIsArray($kept);
		return array_map(static fn (IIndexDocument $document): string => $document->getId(), $kept);
	}
}
