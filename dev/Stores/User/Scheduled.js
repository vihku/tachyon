import ko from 'ko';

import { getNotification } from 'Common/Translator';
import Remote from 'Remote/User/Fetch';

/**
 * vihku: the signed-in user's scheduled messages (JMAP EmailSubmission on the
 * mail server). `enabled` is false when the server-side JMAP link is not set up.
 */
export const ScheduledUserStore = {
	enabled: ko.observable(false),
	list: ko.observableArray(),
	loading: ko.observable(false),

	reload() {
		this.loading(true);
		return new Promise(resolve =>
			Remote.request('ScheduledList', (iError, data) => {
				this.loading(false);
				if (!iError && data?.Result) {
					this.enabled(!!data.Result.enabled);
					this.list(data.Result.list || []);
				}
				resolve(iError);
			})
		);
	},

	cancel(id) {
		return new Promise((resolve, reject) =>
			Remote.request('ScheduledCancel', (iError, data) => {
				if (iError) {
					const detail = data?.messageAdditional;
					reject(getNotification(iError, data?.message) + (detail ? ': ' + detail : ''));
				} else {
					resolve();
				}
			}, { id: id })
		);
	}
};
