<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\AuditLog;

use OCA\Files_FullTextSearch\AuditLog\AuditLogger;
use OCA\Files_FullTextSearch\AuditLog\Operation;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class AuditLoggerTest extends TestCase {
	private IEventDispatcher&MockObject $eventDispatcher;
	private AuditLogger $auditLogger;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->auditLogger = new AuditLogger($this->eventDispatcher);
	}

	public function testLog(): void {
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(function (CriticalActionPerformedEvent $event): bool {
				$this->assertSame('Settings changed: %s', $event->getLogMessage());
				$this->assertSame(['keys' => 'files_pdf'], $event->getParameters());
				$this->assertFalse($event->getObfuscateParameters());
				$this->assertTrue(AuditEvents::hasOperation($event, 'files_fulltextsearch.settings.updated'));
				return true;
			}));

		$this->auditLogger->log(Operation::SettingsUpdated, 'Settings changed: %s', ['keys' => 'files_pdf']);
	}
}
