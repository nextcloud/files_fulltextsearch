<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Listeners;

use OCA\Files_Trashbin\Events\NodeRestoredEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\InvalidPathException;
use OCP\Files\NotFoundException;
use OCP\FullTextSearch\Model\IIndex;

/**
 * Queues a file or folder restored from the trash bin for a full index.
 *
 * Deleting a node marks its index for removal, and the restore itself is only
 * seen as a rename, which updates the metadata of an index that no longer
 * exists. The content of a restored folder keeps its indexes, and the rename
 * already updates their metadata.
 *
 * @template-implements IEventListener<NodeRestoredEvent>
 */
class FileRestored extends ListenersCore implements IEventListener {
	#[\Override]
	public function handle(Event $event): void {
		if (!($event instanceof NodeRestoredEvent) || !$this->registerFullTextSearchServices()) {
			return;
		}

		$node = $event->getTarget();
		$userId = $node->getOwner()?->getUID() ?? $this->userSession->getUser()?->getUID() ?? '';
		if ($userId === '') {
			return;
		}

		try {
			$this->fullTextSearchManager->createIndex(
				'files', (string)$node->getId(), $userId, IIndex::INDEX_FULL
			);
		} catch (InvalidPathException|NotFoundException $e) {
			$this->logger->warning('issue while queuing restored file for index', ['exception' => $e]);
		}
	}
}
