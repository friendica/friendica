<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Util;

use Friendica\App\BaseURL;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Event\EventDispatcher;
use Friendica\Event\EmailerSendEvent;
use Friendica\Event\EmailerSendPrepareEvent;
use Friendica\Object\EMail\IEmail;
use Friendica\Test\MockedTestCase;
use Friendica\Test\Util\EmailerSpy;
use Friendica\Test\Util\SampleMailBuilder;
use Mockery\MockInterface;
use Psr\Log\NullLogger;

/**
 * Emailer has to dispatch EmailerSendPrepareEvent and EmailerSendEvent on every send().
 *
 * SMTP addons like phpmailer hook into those two events through the HookEventBridge.
 * If they aren't dispatched, delivery silently falls back to PHP mail() and nothing
 * gets sent on hosts without a relaying MTA.
 *
 * @see https://github.com/friendica/friendica/issues/15998
 */
class EmailerTest extends MockedTestCase
{
	private EventDispatcher $eventDispatcher;

	protected function setUp(): void
	{
		parent::setUp();

		$this->eventDispatcher = new EventDispatcher();
		EmailerSpy::$MAIL_DATA = [];
	}

	protected function tearDown(): void
	{
		EmailerSpy::$MAIL_DATA = [];

		parent::tearDown();
	}

	public function testSendDispatchesThePrepareEvent(): void
	{
		$dispatched = [];

		$this->eventDispatcher->addListener(
			EmailerSendPrepareEvent::NAME,
			function (EmailerSendPrepareEvent $event) use (&$dispatched): void {
				$dispatched[] = $event->getEmail();
			},
		);

		$this->createEmailer()->send($this->createEmail());

		self::assertCount(1, $dispatched);
		self::assertInstanceOf(IEmail::class, $dispatched[0]);
	}

	public function testSendDispatchesTheSendEvent(): void
	{
		$dispatched = [];

		$this->eventDispatcher->addListener(
			EmailerSendEvent::NAME,
			function (EmailerSendEvent $event) use (&$dispatched): void {
				$dispatched[] = $event;
			},
		);

		$this->createEmailer()->send($this->createEmail());

		self::assertCount(1, $dispatched);
		self::assertSame('recipient@friendica.local', $dispatched[0]->getToAddress());
		self::assertSame('Test Subject', $dispatched[0]->getSubject());
		self::assertFalse($dispatched[0]->isSent());
	}

	/**
	 * This is what an SMTP addon does: it delivers the mail itself and marks it as sent.
	 */
	public function testListenerMarkingTheMailAsSentSkipsTheMailFallback(): void
	{
		$this->eventDispatcher->addListener(
			EmailerSendEvent::NAME,
			function (EmailerSendEvent $event): void {
				$event->setSent(true);
			},
		);

		self::assertTrue($this->createEmailer()->send($this->createEmail()));
		self::assertSame([], EmailerSpy::$MAIL_DATA, 'mail() must not be called once a listener sent the mail');
	}

	/**
	 * A listener may drop the mail entirely by removing it from the event.
	 */
	public function testPrepareListenerCanCancelTheMail(): void
	{
		$this->eventDispatcher->addListener(
			EmailerSendPrepareEvent::NAME,
			function (EmailerSendPrepareEvent $event): void {
				$event->setEmail(null);
			},
		);

		self::assertTrue($this->createEmailer()->send($this->createEmail()));
		self::assertSame([], EmailerSpy::$MAIL_DATA);
	}

	public function testSendFallsBackToMailWithoutListeners(): void
	{
		self::assertTrue($this->createEmailer()->send($this->createEmail()));
		self::assertSame('recipient@friendica.local', EmailerSpy::$MAIL_DATA['to']);
	}

	public function testSendPassesHeadersAndBodyToMail(): void
	{
		[$config, $pConfig, $l10n, $baseUrl] = $this->createMailDependencies();

		$pConfig->shouldReceive('get')->withArgs(['1', 'system', 'email_textonly'])->andReturn(false)->once();

		$builder = new SampleMailBuilder($l10n, $baseUrl, $config, new NullLogger());

		$testEmail = $builder
			->withRecipient('recipient@friendica.local')
			->withMessage('Test Subject', "Test Message<b>Bold</b>", 'Test Text')
			->withSender('Sender', 'sender@friendica.local')
			->forUser(['uid' => 1])
			->addHeader('Message-ID', 'first Id')
			->build(true);

		$emailer = new EmailerSpy($config, $pConfig, $baseUrl, new NullLogger(), $l10n, new EventDispatcher());

		self::assertTrue($emailer->send($testEmail));

		self::assertStringContainsString("X-Friendica-Host: friendica.local", EmailerSpy::$MAIL_DATA['headers']);
		self::assertStringContainsString("X-Friendica-Platform: Friendica", EmailerSpy::$MAIL_DATA['headers']);
		self::assertStringContainsString("List-ID: <notification.friendica.local>", EmailerSpy::$MAIL_DATA['headers']);
		self::assertStringContainsString("List-Archive: <http://friendica.local/notifications/system>", EmailerSpy::$MAIL_DATA['headers']);
		self::assertStringContainsString("Reply-To: Sender <sender@friendica.local>", EmailerSpy::$MAIL_DATA['headers']);
		self::assertStringContainsString("MIME-Version: 1.0", EmailerSpy::$MAIL_DATA['headers']);
		// Base64 "Test Text"
		self::assertStringContainsString(chunk_split(base64_encode('Test Text')), EmailerSpy::$MAIL_DATA['body']);
		// Base64 "Test Message<b>Bold</b>"
		self::assertStringContainsString(chunk_split(base64_encode("Test Message<b>Bold</b>")), EmailerSpy::$MAIL_DATA['body']);
		self::assertEquals("Test Subject", EmailerSpy::$MAIL_DATA['subject']);
		self::assertEquals("recipient@friendica.local", EmailerSpy::$MAIL_DATA['to']);
		self::assertEquals("-f sender@friendica.local", EmailerSpy::$MAIL_DATA['parameters']);
	}

	public function testTwoMessageIds(): void
	{
		[$config, $pConfig, $l10n, $baseUrl] = $this->createMailDependencies();

		$pConfig->shouldReceive('get')->withArgs(['1', 'system', 'email_textonly'])->andReturn(false)->once();

		$builder = new SampleMailBuilder($l10n, $baseUrl, $config, new NullLogger());

		$testEmail = $builder
			->withRecipient('recipient@friendica.local')
			->withMessage('Test Subject', "Test Message<b>Bold</b>", 'Test Text')
			->withSender('Sender', 'sender@friendica.loca')
			->forUser(['uid' => 1])
			->addHeader('Message-ID', 'first Id')
			->addHeader('Message-Id', 'second Id')
			->build(true);

		$emailer = new EmailerSpy($config, $pConfig, $baseUrl, new NullLogger(), $l10n, new EventDispatcher());

		// even in case there are two message ids, send the mail anyway
		self::assertTrue($emailer->send($testEmail));

		// check case sensitive key problem
		self::assertArrayHasKey('Message-ID', $testEmail->getAdditionalMailHeader());
		self::assertArrayHasKey('Message-Id', $testEmail->getAdditionalMailHeader());
	}

	private function createEmailer(): EmailerSpy
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key): string|true => match ([$cat, $key]) {
			['config', 'sender_email'] => 'test@friendica.local',
			['config', 'sitename']     => 'Friendica Social Network',
			default                    => true,
		});

		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('getHost')->willReturn('friendica.local');

		return new EmailerSpy(
			$config,
			$this->createStub(IManagePersonalConfigValues::class),
			$baseUrl,
			new NullLogger(),
			$this->createStub(L10n::class),
			$this->eventDispatcher,
		);
	}

	private function createEmail(): IEmail
	{
		$email = $this->createStub(IEmail::class);
		$email->method('getFromName')->willReturn('Sender');
		$email->method('getFromAddress')->willReturn('sender@friendica.local');
		$email->method('getReplyTo')->willReturn('sender@friendica.local');
		$email->method('getToAddress')->willReturn('recipient@friendica.local');
		$email->method('getSubject')->willReturn('Test Subject');
		$email->method('getMessage')->willReturn('Test Message');
		$email->method('getAdditionalMailHeader')->willReturn([]);
		$email->method('getAdditionalMailHeaderString')->willReturn('');

		return $email;
	}

	/**
	 * @return array{IManageConfigValues&MockInterface, IManagePersonalConfigValues&MockInterface, L10n&MockInterface, BaseURL&MockInterface}
	 */
	private function createMailDependencies(): array
	{
		$config = \Mockery::mock(IManageConfigValues::class);
		$config->shouldReceive('get')->withArgs(['config', 'sender_email'])->andReturn('test@friendica.local')->once();
		$config->shouldReceive('get')->withArgs(['config', 'sitename', 'Friendica Social Network'])->andReturn('Friendica Social Network')->once();
		$config->shouldReceive('get')->withArgs(['system', 'sendmail_params', true])->andReturn(true);

		$pConfig = \Mockery::mock(IManagePersonalConfigValues::class);
		$l10n    = \Mockery::mock(L10n::class);
		$baseUrl = \Mockery::mock(BaseURL::class);
		$baseUrl->shouldReceive('getHost')->andReturn('friendica.local');
		$baseUrl->shouldReceive('__toString')->andReturn('http://friendica.local');

		return [$config, $pConfig, $l10n, $baseUrl];
	}
}
