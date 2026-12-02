/**
 * The Workflow - Notification Extended plugin on a real site.
 *
 * tools/setup-test-site.php gives the site the workflows "Notify [test]" (Draft → Review →
 * Published), in which the plugin works, and "Silent [test]", which it excludes; the group
 * "Reviewers [test]" with Mia (Dutch admin language), Lars (inbox locked), Bob (blocked) and
 * Nina (no email address); Ed; and Alice (an author, no administrator access).
 *
 * Mail goes to tools/smtp-sink.php, which must run (see docs/development.md).
 *
 * The articles here are written by the Super User the specs log in with, so the author and
 * the last modifier are the actor: they are left out, as the transitions do not notify the
 * current user.
 */
describe('Workflow - Notification Extended', () => {
  let site;

  before(() => {
    cy.setupSite().then((ids) => {
      site = ids;
    });
  });

  beforeEach(() => {
    cy.loginToAdmin();
  });

  /**
   * A new article in the given category, saved with "Save"; yields its ID.
   */
  const newArticle = (name, catid) => {
    const title = `${name} ${Date.now()}`;

    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').type(title);
    cy.chooseOption('#jform_catid', catid);
    cy.submitTask('article.apply');
    cy.get('#system-message-container').should('contain.text', 'Article saved');

    return cy.editedId();
  };

  const closeArticle = () => {
    cy.submitTask('article.cancel');
    cy.get('#articleList, .alert, joomla-alert').should('exist');
  };

  /**
   * Run a transition from the edit form of the open article.
   */
  const runTransition = (transition) => {
    cy.chooseOption('#jform_transition', transition);
    cy.submitTask('article.apply');
    cy.get('#system-message-container').should('contain.text', 'Article saved');
  };

  describe('the plugin form', () => {
    it('refuses a workflow that is both included and excluded', () => {
      cy.pluginState().then((plugin) => {
        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${plugin.extension_id}`);
        cy.chooseOption('#jform_params_workflows_included', [site.workflows.notify]);
        cy.chooseOption('#jform_params_workflows_excluded', [site.workflows.notify]);
        cy.submitTask('plugin.apply');

        cy.get('#system-message-container').should('contain.text', 'cannot be both included and excluded');
        cy.get('#system-message-container').should('contain.text', 'Notify [test]');

        // Nothing was stored: the setup's parameters are still there.
        cy.pluginState().its('params').then((params) => {
          const stored = JSON.parse(params);

          expect(stored.workflows_included).to.deep.eq([]);
          expect(stored.workflows_excluded).to.deep.eq([String(site.workflows.silent)]);
        });

        cy.submitTask('plugin.cancel');
      });
    });

    it('adds its options to the transitions of the workflows it works in', () => {
      cy.visit(`/administrator/index.php?option=com_workflow&task=transition.edit&id=${site.transitions['Publish [test]']}&workflow_id=${site.workflows.notify}&extension=com_content.article`);
      cy.get('#jform_options_notification_delivery').should('exist');
      cy.get('#jform_options_notification_delivery').invoke('val').should('eq', 'both');
      cy.get('#jform_options_notification_receivers').should('exist');
      cy.submitTask('transition.cancel');
    });

    const editTransition = (title) => cy.visit(
      `/administrator/index.php?option=com_workflow&task=transition.edit&id=${site.transitions[title]}`
        + `&workflow_id=${site.workflows.notify}&extension=com_content.article`,
    );

    it('shows a transition saved with core\'s plugin as it works, not with the defaults', () => {
      // Core Submit: no Send As, author or last modifier stored.
      editTransition('Core Submit [test]');
      cy.get('#jform_options_notification_send_mail1').should('be.checked');
      cy.get('#jform_options_notification_delivery').invoke('val').should('eq', 'message_or_email');
      cy.get('#jform_options_notification_send_author0').should('be.checked');
      cy.get('#jform_options_notification_send_modified0').should('be.checked');
      cy.get('#jform_options_notification_send_current_user0').should('be.checked');
      cy.submitTask('transition.cancel');
    });

    it('switches Send Notification off when nobody is chosen to receive it', () => {
      // Own Quiet Submit: only the author and the last modifier; switch those off too.
      editTransition('Own Quiet Submit [test]');
      cy.get('#jform_options_notification_send_mail1').should('be.checked');
      cy.get('#jform_options_notification_send_author0').check({ force: true });
      cy.get('#jform_options_notification_send_modified0').check({ force: true });
      cy.submitTask('transition.apply');

      cy.get('#system-message-container').should('contain.text', 'Send Notification has been switched off: no receivers were chosen');
      cy.get('#jform_options_notification_send_mail0').should('be.checked');
      cy.submitTask('transition.cancel');
    });

    it('warns when user groups without private messages only get private messages', () => {
      // Core Submit: the Reviewers; add Author (3, no administrator) and send private messages only.
      editTransition('Core Submit [test]');
      cy.chooseOption('#jform_options_notification_delivery', 'message');
      cy.chooseOption('#jform_options_notification_groups', [site.reviewers, 3]);
      cy.submitTask('transition.apply');

      cy.get('#system-message-container').should('contain.text', "Some members of these user groups can't receive private messages");
      cy.get('#system-message-container').should('contain.text', 'Author');
      cy.get('#system-message-container').should('not.contain.text', 'Reviewers [test]');
      cy.get('#jform_options_notification_send_mail1').should('be.checked');

      // With "Private message, else email" there is nothing to warn about.
      cy.chooseOption('#jform_options_notification_delivery', 'message_or_email');
      cy.submitTask('transition.apply');
      cy.get('#system-message-container').should('contain.text', 'Item saved');
      cy.get('#system-message-container').should('not.contain.text', "can't receive private messages");
      cy.submitTask('transition.cancel');
    });
  });

  describe('a transition in a workflow the plugin works in', () => {
    it('sends private messages to the reviewers, each in their own language', () => {
      newArticle('Submit notification test', site.categories.notify).then(() => {
        cy.markSent().then((mark) => {
          runTransition(site.transitions['Submit [test]']);
          cy.get('#system-message-container').should('contain.text', 'Notification sent: 2 private message(s), 0 email(s)');

          cy.sentSince(mark).then((sent) => {
            // Lars locked his inbox, Bob is blocked, and the author is the actor.
            expect(sent.messages.map((m) => m.username)).to.deep.eq(['mia-test', 'nina-test']);

            // No transition mails. com_messages mails Mia of her new message itself
            // ("mail_on_new"); Nina has no address for that.
            expect(sent.mails.filter((mail) => mail.subject.includes('is now in stage'))).to.deep.eq([]);
            expect(sent.mails.map((mail) => mail.to)).to.deep.eq(['mia@example.invalid']);

            const [mia, nina] = sent.messages;

            expect(mia.subject).to.match(/^De fase van ".*" is veranderd$/);
            expect(nina.subject).to.match(/^The stage of ".*" has been changed$/);
            expect(nina.message).to.contain('New stage: Review');
            expect(nina.message).to.contain('Please review this &lt;b&gt;soon&lt;/b&gt;.');
            expect(Number(nina.from)).to.eq(site.admin);
          });
        });
        closeArticle();
      });
    });

    it('sends a message and a mail through the mail template', () => {
      newArticle('Publish notification test', site.categories.notify).then(() => {
        runTransition(site.transitions['Submit [test]']);

        cy.markSent().then((mark) => {
          runTransition(site.transitions['Publish [test]']);
          cy.get('#system-message-container').should('contain.text', 'Notification sent: 1 private message(s), 1 email(s)');

          cy.sentSince(mark).then((sent) => {
            expect(sent.messages.map((m) => m.username)).to.deep.eq(['ed-test']);

            // The mail template's subject: "{SITENAME}: "{TITLE}" is now in stage {STAGE}".
            const transitionMails = sent.mails.filter((mail) => mail.subject.includes('is now in stage'));

            expect(transitionMails.map((mail) => mail.to)).to.deep.eq(['ed@example.invalid']);
            expect(transitionMails[0].subject).to.contain('Publish notification test');
            expect(transitionMails[0].subject).to.match(/is now in stage Published$/);
          });
        });
        closeArticle();
      });
    });
  });

  describe('a transition in a workflow the plugin excludes', () => {
    it('sends nothing', () => {
      newArticle('Silent notification test', site.categories.silent).then(() => {
        cy.markSent().then((mark) => {
          runTransition(site.transitions['Silent Submit [test]']);
          cy.get('#system-message-container').should('not.contain.text', 'Notification sent');

          cy.sentSince(mark).then((sent) => {
            expect(sent.messages).to.deep.eq([]);
            expect(sent.mails).to.deep.eq([]);
          });
        });
        closeArticle();
      });
    });
  });
});
