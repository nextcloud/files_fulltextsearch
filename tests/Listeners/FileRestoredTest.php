<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Listeners;

use OC\AppFramework\Bootstrap\Coordinator;
use OCA\Files_FullTextSearch\Listeners\FileRestored;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCA\Files_FullTextSearch\Service\FilesService;
use OCA\Files_Trashbin\Events\NodeRestoredEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\FullTextSearch\Model\IIndex;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

class FileRestoredTest extends TestCase {
	private IFullTextSearchManager&MockObject $fullTextSearchManager;
	private IUserSession&MockObject $userSession;
	private FileRestored $listener;

	/** @var list<array{string, string}> document id and user id of each queued index */
	private array $queued = [];

	#[\Override]
	protected function setUp(): void {
		parent::setUp();

		$this->fullTextSearchManager = $this->createMock(IFullTextSearchManager::class);
		$this->fullTextSearchManager->method('isAvailable')->willReturn(true);
		$this->fullTextSearchManager->method('createIndex')
			->willReturnCallback(function (string $providerId, string $documentId, string $userId, int $status): IIndex {
				$this->assertSame('files', $providerId);
				$this->assertSame(IIndex::INDEX_FULL, $status);
				$this->queued[] = [$documentId, $userId];
				return $this->createMock(IIndex::class);
			});

		$this->userSession = $this->createMock(IUserSession::class);

		$this->listener = new FileRestored(
			$this->createMock(Coordinator::class),
			$this->userSession,
			$this->fullTextSearchManager,
			$this->createMock(FilesService::class),
			$this->createMock(ConfigService::class),
			$this->createMock(LoggerInterface::class),
		);
	}

	private function user(string $userId): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		return $user;
	}

	private function file(int $id, ?string $ownerId = 'alice'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getOwner')->willReturn($ownerId === null ? null : $this->user($ownerId));
		return $file;
	}

	private function folder(int $id): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);
		$folder->method('getOwner')->willReturn($this->user('alice'));
		$folder->expects($this->never())->method('getDirectoryListing');
		return $folder;
	}

	private function restore(Node $target): void {
		$this->listener->handle(new NodeRestoredEvent($this->createMock(Node::class), $target));
	}

	public function testRestoredFileIsQueuedForFullIndex(): void {
		$this->restore($this->file(42));

		$this->assertSame([['42', 'alice']], $this->queued);
	}

	public function testRestoredFolderIsQueuedWithoutItsContent(): void {
		// the content of a restored folder keeps its indexes, updated by the rename
		$this->restore($this->folder(10));

		$this->assertSame([['10', 'alice']], $this->queued);
	}

	public function testSessionUserIsUsedWhenOwnerIsUnknown(): void {
		$this->userSession->method('getUser')->willReturn($this->user('bob'));

		$this->restore($this->file(42, null));

		$this->assertSame([['42', 'bob']], $this->queued);
	}

	public function testNothingIsQueuedWithoutUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->restore($this->file(42, null));

		$this->assertSame([], $this->queued);
	}

	public function testNothingIsQueuedWhenFullTextSearchIsUnavailable(): void {
		$manager = $this->createMock(IFullTextSearchManager::class);
		$manager->method('isAvailable')->willReturn(false);
		$manager->expects($this->never())->method('createIndex');

		$listener = new FileRestored(
			$this->createMock(Coordinator::class),
			$this->userSession,
			$manager,
			$this->createMock(FilesService::class),
			$this->createMock(ConfigService::class),
			$this->createMock(LoggerInterface::class),
		);
		$listener->handle(new NodeRestoredEvent($this->createMock(Node::class), $this->file(42)));
	}

	public function testOtherEventsAreIgnored(): void {
		$this->listener->handle(new NodeRenamedEvent($this->file(41), $this->file(42)));

		$this->assertSame([], $this->queued);
	}
}
