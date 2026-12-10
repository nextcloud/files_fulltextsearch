<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OCA\Files_FullTextSearch\AuditLog\Operation;
use OCA\Files_FullTextSearch\ConfigLexicon;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCP\AppFramework\Services\IAppConfig;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Test\TestCase;

class ConfigServiceTest extends TestCase {
	private array $events = [];
	private ConfigService $service;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$eventDispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->events[] = $event;
		});
		$this->service = new ConfigService($this->createMock(IAppConfig::class), $eventDispatcher);
	}

	public function testSetConfigLogsWrittenKeys(): void {
		$this->service->setConfig([
			ConfigLexicon::FILES_PDF => true,
			'unknown_key' => 'x',
			ConfigLexicon::FILES_SIZE => 20,
		]);

		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(CriticalActionPerformedEvent::class, $this->events[0]);
		$this->assertSame('Files full text search settings were changed: %s', $this->events[0]->getLogMessage());
		$this->assertSame(['keys' => 'files_pdf, files_size'], $this->events[0]->getParameters());
		$this->assertSame(Operation::SettingsUpdated->value, $this->events[0]->getOperation());
	}

	public function testSetConfigWithoutKnownKeysIsNotLogged(): void {
		$this->service->setConfig(['unknown_key' => 'x']);

		$this->assertSame([], $this->events);
	}
}
