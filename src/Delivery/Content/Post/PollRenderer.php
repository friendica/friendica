<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Post;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Post;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Base\Util\DateTimeFormat;

/**
 * Renders the poll of a post with its results and, while the viewer can still vote, the vote form
 */
final readonly class PollRenderer
{
	public function __construct(
		private PollVote $pollVotes,
		private FormSecurityToken $formSecurityToken,
		private L10n $l10n,
	) {}

	/**
	 * @param array $item Post with the fields id, uri-id, question-id, question-multiple, question-voters and question-end-time
	 * @param int   $uid  Id of the viewing user, 0 for visitors
	 * @return string HTML of the poll, empty if the post has no poll
	 * @throws \Exception
	 */
	public function render(array $item, int $uid): string
	{
		if (empty($item['question-id'])) {
			return '';
		}

		$voters  = (int) ($item['question-voters'] ?? 0);
		$endTime = (string) ($item['question-end-time'] ?? '');
		if ($endTime <= DBA::NULL_DATETIME) {
			$endTime = '';
		}

		$isOpen   = ($endTime === '') || ($endTime > DateTimeFormat::utcNow());
		$authorId = $uid ? Contact::getPublicIdByUserId($uid) : 0;
		$choices  = $authorId ? $this->pollVotes->getChoices($item['uri-id'], $authorId) : [];
		$hasVoted = !empty($choices);
		$isAuthor = $authorId && Post::exists(['uri-id' => $item['uri-id'], 'origin' => true, 'author-id' => $authorId]);

		// The author always sees the results
		$hideTotals = $isOpen && !empty(Question::getByURIId($item['uri-id'], ['hide-totals'])['hide-totals'])
			&& !($uid && Post::exists(['uri-id' => $item['uri-id'], 'uid' => $uid, 'origin' => true]));

		$options = QuestionOption::getByURIId($item['uri-id']);

		// Like Mastodon, the number of votes is the base when the remote system doesn't transmit the number of voters
		$base = $voters ?: array_sum(array_column($options, 'replies'));

		foreach ($options as $key => $option) {
			$options[$key]['own'] = in_array((int) $option['id'], $choices, true);

			if ($hideTotals) {
				$options[$key]['vote']    = $option['name'];
				$options[$key]['percent'] = 0;
			} elseif ($base > 0) {
				$percent                  = $option['replies'] / $base * 100;
				$options[$key]['vote']    = $this->l10n->tt('%2$s (%3$d%%, %1$d vote)', '%2$s (%3$d%%, %1$d votes)', $option['replies'] ?? 0, $option['name'], round($percent, 1));
				$options[$key]['percent'] = round($percent, 1);
			} else {
				$options[$key]['vote']    = $this->l10n->tt('%2$s (%1$d vote)', '%2$s (%1$d votes)', $option['replies'] ?? 0, $option['name']);
				$options[$key]['percent'] = 0;
			}
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/question.tpl'), [
			'$item_id'       => $item['id'] ?? 0,
			'$options'       => $options,
			'$summary'       => $this->summary($voters, $endTime, $hideTotals),
			'$can_vote'      => $uid && $isOpen && !$hasVoted && !$isAuthor,
			'$multiple'      => (bool) $item['question-multiple'],
			'$vote_label'    => $this->l10n->t('Vote'),
			'$vote_recorded' => $this->l10n->t('Your vote has been recorded.'),
			'$vote_failed'   => $this->l10n->t('Your vote could not be recorded. Please try again.'),
			'$vote_legend'   => $this->l10n->t('Poll options'),
			'$own_choice'    => $this->l10n->t('Your choice'),
			'$vote_token'    => $uid ? $this->formSecurityToken->create(PollVoting::FORM_TOKEN) : '',
		]);
	}

	private function summary(int $voters, string $endTime, bool $hideTotals): string
	{
		if ($voters && $endTime) {
			$summary = $this->l10n->tt('%d voter. Poll end: %s', '%d voters. Poll end: %s', $voters, $this->l10n->relativeDateTime($endTime));
		} elseif ($voters) {
			$summary = $this->l10n->tt('%d voter.', '%d voters.', $voters);
		} elseif ($endTime) {
			$summary = $this->l10n->t('Poll end: %s', $this->l10n->relativeDateTime($endTime));
		} else {
			$summary = '';
		}

		if ($hideTotals) {
			$summary = trim($summary . ' ' . $this->l10n->t('Results are shown when the poll ends.'));
		}

		return $summary;
	}
}
