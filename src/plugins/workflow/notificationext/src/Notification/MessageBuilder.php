<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.notificationext
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Notificationext\Notification;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The text of a notification, in the receiver's language.
 *
 * - The private message (subject and HTML body), as core's Notification plugin writes
 *   it. com_messages shows both subject and body unescaped, so every value is escaped
 *   here: titles and names can contain "<".
 * - The values of the mail template's tags. Those are left as they are: the mail
 *   template escapes them in an HTML mail (TransitionMail::UNSAFE_TAGS). The link to the
 *   item depends on what the receiver may do with it (ItemAccess).
 *
 * The extra text of the transition may be a language key; it is translated too.
 */
final class MessageBuilder
{
	public const SUBJECT = 'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_SUBJECT';

	public const MESSAGE = 'PLG_WORKFLOW_NOTIFICATIONEXT_ON_TRANSITION_MSG';

	public const NO_TITLE = 'PLG_WORKFLOW_NOTIFICATIONEXT_NO_TITLE';

	public const NO_ACTOR = 'PLG_WORKFLOW_NOTIFICATIONEXT_NO_ACTOR';

	public function __construct(
		private readonly Notice $notice,
		private readonly string $text,
		private readonly ItemAccess $access
	) {
	}

	/**
	 * The subject of the private message. Only "<" and ">" are escaped: the message
	 * list escapes the subject itself, so "&" would show as "&amp;" there.
	 */
	public function subject(Translator $translator): string
	{
		$subject = self::format($translator->translate(self::SUBJECT), [$this->title($translator)]);

		return str_replace(['<', '>'], ['&lt;', '&gt;'], $subject);
	}

	/**
	 * The body of the private message, HTML.
	 */
	public function body(Translator $translator): string
	{
		$body = self::format(
			$translator->translate(self::MESSAGE),
			[
				self::escape($this->title($translator)),
				self::escape($translator->translate($this->notice->transitionTitle)),
				self::escape($this->actor($translator)),
				self::escape($translator->translate($this->notice->stageTitle)),
			]
		);

		if ($this->text !== '') {
			$body .= "<br>\n" . nl2br(self::escape($translator->translate($this->text)), false);
		}

		return $body;
	}

	/**
	 * The values of the mail template's tags (TransitionMail::TAGS), not escaped.
	 *
	 * The link depends on what the receiver may do, as in core's "New Article Submitted"
	 * email (plg_content_joomla):
	 *
	 * - who may log in to the administrator and manage the component: the item there, in
	 *   the block {ADMIN}...{/ADMIN};
	 * - else, in the block {SITE}...{/SITE}: the item's page when it is published and its
	 *   access level is one of the receiver's view levels; the page to edit it on the site
	 *   when it is not published and the receiver may edit it;
	 * - anybody else: no link.
	 *
	 * A block without a link is left out: com_mails repeats a block for each entry of a
	 * list, so an empty list removes it.
	 *
	 * @return  array<string, string|list<array<string, string>>>
	 */
	public function templateData(Translator $translator, Recipient $receiver): array
	{
		$manages  = $this->access->mayManage($receiver, self::component($this->notice->asset));
		$adminUrl = $manages ? $this->notice->itemAdminUrl : '';
		$siteUrl  = $manages ? '' : $this->siteUrl($receiver);

		// In the order of TransitionMail::TAGS: the texts others write last.
		return [
			'admin'          => $adminUrl !== '' ? [['item_admin_url' => $adminUrl]] : [],
			'site'           => $siteUrl !== '' ? [['item_site_url' => $siteUrl]] : [],
			'item_admin_url' => $adminUrl,
			'item_site_url'  => $siteUrl,
			'sitename'       => $this->notice->siteName,
			'siteurl'        => $this->notice->siteUrl,
			'stage'          => $translator->translate($this->notice->stageTitle),
			'transition'     => $translator->translate($this->notice->transitionTitle),
			'actor'          => $this->actor($translator),
			'receiver'       => $receiver->name,
			'text'           => $this->text !== '' ? $translator->translate($this->text) : '',
			'title'          => $this->title($translator),
		];
	}

	/**
	 * The link on the site for a receiver who may not manage the component.
	 */
	private function siteUrl(Recipient $receiver): string
	{
		if ($this->notice->itemSiteUrl !== '') {
			return $this->access->mayView($receiver, $this->notice->accessLevel) ? $this->notice->itemSiteUrl : '';
		}

		if ($this->notice->itemSiteEditUrl === '') {
			return '';
		}

		return $this->access->mayEdit($receiver, $this->notice->asset, $this->notice->authorId) ? $this->notice->itemSiteEditUrl : '';
	}

	/**
	 * com_content.article.7 → com_content
	 */
	private static function component(string $asset): string
	{
		$dot = strpos($asset, '.');

		return $dot === false ? '' : substr($asset, 0, $dot);
	}

	private function title(Translator $translator): string
	{
		return $this->notice->itemTitle !== '' ? $this->notice->itemTitle : $translator->translate(self::NO_TITLE);
	}

	private function actor(Translator $translator): string
	{
		return $this->notice->actorName !== '' ? $this->notice->actorName : $translator->translate(self::NO_ACTOR);
	}

	private static function escape(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * sprintf(), but a translation with placeholders that don't fit (a broken language
	 * override) gives the text with the values after it, rather than an error that would
	 * end the transition.
	 *
	 * @param   list<string>  $values
	 */
	private static function format(string $pattern, array $values): string
	{
		try {
			return vsprintf($pattern, $values);
		} catch (\ValueError) {
			return $pattern . ' ' . implode(' / ', $values);
		}
	}
}
