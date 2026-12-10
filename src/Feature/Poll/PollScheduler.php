<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Feature\Poll;

use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\Base\Util\DateTimeFormat;

/**
 * Schedules the background jobs of polls
 */
class PollScheduler
{
	/**
	 * Transmit the vote counts of a local poll. Further calls within a minute are combined into one job.
	 *
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @throws \Exception
	 */
	public function scheduleUpdate(int $uriId): void
	{
		Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => DateTimeFormat::utc('now + 1 minute')], 'UpdatePoll', $uriId);
	}

	/**
	 * Fetch the current counts of a remote poll
	 *
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @throws \Exception
	 */
	public function scheduleRefresh(int $uriId): void
	{
		Worker::add(Worker::PRIORITY_HIGH, 'RefreshPoll', $uriId);
	}

	/**
	 * Deliver the votes of a local user on a remote poll to its author
	 *
	 * @param int   $uid     Id of the voting user
	 * @param int   $uriId   Id of the item-uri table entry of the question
	 * @param int[] $choices Ids of the selected options
	 * @throws \Exception
	 */
	public function scheduleDelivery(int $uid, int $uriId, array $choices): void
	{
		// A single job sends the choices one after another, some systems reject votes that arrive in parallel
		Worker::add(Worker::PRIORITY_HIGH, 'SendPollVote', $uid, $uriId, ...$choices);
	}

	/**
	 * Close a poll at its end time: notify the local participants, and transmit the final counts of a local poll.
	 *
	 * The end time is part of the job, so a changed end time gets a job of its own. The job of a previous
	 * end time doesn't do anything when it runs, since the end time doesn't match anymore.
	 *
	 * @param int    $uriId   Id of the item-uri table entry of the question
	 * @param string $endTime End time of the poll in UTC
	 * @throws \Exception
	 */
	public function scheduleClosing(int $uriId, string $endTime): void
	{
		if (($endTime === '') || ($endTime <= DBA::NULL_DATETIME)) {
			return;
		}

		Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => $endTime], 'UpdatePoll', $uriId, $endTime);
	}

	/**
	 * Close a remote poll a few minutes after its end time: fetch the final counts and notify the local voters.
	 * The delay gives the remote system the time to count the last votes.
	 *
	 * @param int    $uriId   Id of the item-uri table entry of the question
	 * @param string $endTime End time of the poll in UTC
	 * @throws \Exception
	 */
	public function scheduleFinalCheck(int $uriId, string $endTime): void
	{
		if (($endTime === '') || ($endTime <= DBA::NULL_DATETIME)) {
			return;
		}

		Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => DateTimeFormat::utc($endTime . ' + 5 minutes')], 'UpdatePoll', $uriId, $endTime);
	}
}
