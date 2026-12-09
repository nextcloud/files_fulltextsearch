<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Listeners;

use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Cache\CacheEntryInsertedEvent;
use OCP\Files\Cache\CacheEntryRemovedEvent;
use OCP\Files\Cache\CacheEntryUpdatedEvent;
use OCP\Files\FileInfo;
use OCP\Files\IHomeStorage;
use OCP\Files\InvalidPathException;
use OCP\Files\NotFoundException;
use OCP\FullTextSearch\Model\IIndex;

/**
 * Queues files that reach the file cache without a node event, e.g. files
 * added to an external storage outside of Nextcloud and found by a scan.
 *
 * @template-implements IEventListener<CacheEntryInsertedEvent|CacheEntryUpdatedEvent|CacheEntryRemovedEvent>
 */
class FileCacheChanged extends ListenersCore implements IEventListener {
	#[\Override]
	public function handle(Event $event): void {
		// changes in home storages always come with a node event, app data is never indexed
		$storage = $event->getStorage();
		if ($storage->instanceOfStorage(IHomeStorage::class) || str_starts_with($event->getPath(), 'appdata_')) {
			return;
		}

		if (!$this->registerFullTextSearchServices()) {
			return;
		}

		$fileId = $event->getFileId();
		try {
			if ($event instanceof CacheEntryRemovedEvent) {
				$this->fullTextSearchManager->updateIndexStatus('files', (string)$fileId, IIndex::INDEX_REMOVE, true);
				return;
			}

			if ($event instanceof CacheEntryUpdatedEvent) {
				$entry = $storage->getCache()->get($fileId);
				if ($entry === false || $entry->getMimeType() === FileInfo::MIMETYPE_FOLDER) {
					return;
				}
			}

			$userId = $this->filesService->getUserWithAccess($fileId);
			if ($userId === null) {
				return;
			}

			$this->fullTextSearchManager->createIndex('files', (string)$fileId, $userId, IIndex::INDEX_FULL);
		} catch (InvalidPathException|NotFoundException $e) {
			$this->logger->warning('issue while updating index status', ['exception' => $e]);
		}
	}
}
