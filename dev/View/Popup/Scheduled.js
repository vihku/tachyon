import ko from 'ko';

import { UNUSED_OPTION_VALUE } from 'Common/Consts';
import { setFolderETag } from 'Common/Cache';
import { folderInformation } from 'Common/Folders';
import { i18n, timestampToString } from 'Common/Translator';

import { FolderUserStore } from 'Stores/User/Folder';
import { MessagelistUserStore } from 'Stores/User/Messagelist';
import { ScheduledUserStore } from 'Stores/User/Scheduled';

import { AbstractViewPopup } from 'Knoin/AbstractViews';

const FORMAT = {weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'},
	refreshFolder = name => {
		if (name && UNUSED_OPTION_VALUE !== name) {
			setFolderETag(name, '');
			FolderUserStore.currentFolderFullName() === name
				? MessagelistUserStore.reload(true)
				: folderInformation(name);
		}
	};

/**
 * vihku: list of the user's scheduled messages, each with a cancel button.
 * A cancelled message moves from Sent to Drafts, so it can be edited and sent again.
 */
export class ScheduledPopupView extends AbstractViewPopup {
	constructor() {
		super('Scheduled');
		this.list = ScheduledUserStore.list;
		this.loading = ScheduledUserStore.loading;
		this.error = ko.observable('');
		this.notice = ko.observable('');
		this.cancelling = ko.observable('');
		this.cancelLabel = i18n('SCHEDULED/CANCEL');
	}

	onShow() {
		this.error('');
		this.notice('');
		ScheduledUserStore.reload();
	}

	sendAtText(item) {
		return timestampToString(item.sendAt, FORMAT);
	}

	toText(item) {
		return (item.to || []).join(', ');
	}

	subjectText(item) {
		return item.subject || i18n('MESSAGE/EMPTY_SUBJECT_TEXT');
	}

	cancelItem(item) {
		if (this.cancelling()) {
			return;
		}
		this.error('');
		this.notice('');
		this.cancelling(item.id);
		ScheduledUserStore.cancel(item.id)
			.then(() => {
				this.notice(i18n('SCHEDULED/CANCELLED'));
				refreshFolder(FolderUserStore.draftsFolder());
				refreshFolder(FolderUserStore.sentFolder());
			})
			.catch(e => this.error(String(e)))
			.finally(() => {
				this.cancelling('');
				ScheduledUserStore.reload();
			});
	}
}
