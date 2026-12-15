<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Files_FullTextSearch\Tests\Service;

use OCA\Files_FullTextSearch\AuditLog\AuditLogger;
use OCA\Files_FullTextSearch\AuditLog\Operation;
use OCA\Files_FullTextSearch\ConfigLexicon;
use OCA\Files_FullTextSearch\Service\ConfigService;
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class ConfigServiceTest extends TestCase {
	private AuditLogger&MockObject $auditLogger;
	private ConfigService $service;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->service = new ConfigService($this->createMock(IAppConfig::class), $this->auditLogger);
	}

	public function testSetConfigLogsWrittenKeys(): void {
		$this->auditLogger->expects($this->once())
			->method('log')
			->with(Operation::SettingsUpdated, 'Files full text search settings were changed: %s', ['keys' => 'files_pdf, files_size']);

		$this->service->setConfig([
			ConfigLexicon::FILES_PDF => true,
			'unknown_key' => 'x',
			ConfigLexicon::FILES_SIZE => 20,
		]);
	}

	public function testSetConfigWithoutKnownKeysIsNotLogged(): void {
		$this->auditLogger->expects($this->never())->method('log');

		$this->service->setConfig(['unknown_key' => 'x']);
	}
}
