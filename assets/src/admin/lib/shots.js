/**
 * Screenshots of the help articles, made by bin/guide-shots.mjs (npm run guides:shots).
 * Do not edit: run the script again. Marks are x, y, width, height in percent.
 */
import shotContactsList from '../../../images/guides/contacts-list.jpg';
import shotImportFile from '../../../images/guides/import-file.jpg';
import shotImportMap from '../../../images/guides/import-map.jpg';
import shotImportExisting from '../../../images/guides/import-existing.jpg';
import shotImportDone from '../../../images/guides/import-done.jpg';
import shotFormsNew from '../../../images/guides/forms-new.jpg';
import shotFormFields from '../../../images/guides/form-fields.jpg';
import shotFormAfter from '../../../images/guides/form-after.jpg';
import shotFormPrivacy from '../../../images/guides/form-privacy.jpg';
import shotFormEmbed from '../../../images/guides/form-embed.jpg';
import shotFormAddPage from '../../../images/guides/form-add-page.jpg';
import shotServicesWebsite from '../../../images/guides/services-website.jpg';
import shotPortalBookingPage from '../../../images/guides/portal-booking-page.jpg';
import shotSettingsBooking from '../../../images/guides/settings-booking.jpg';
import shotServicesList from '../../../images/guides/services-list.jpg';
import shotServiceForm from '../../../images/guides/service-form.jpg';
import shotServiceFormTeam from '../../../images/guides/service-form-team.jpg';
import shotTeamHours from '../../../images/guides/team-hours.jpg';
import shotTeamMeetingLink from '../../../images/guides/team-meeting-link.jpg';
import shotTeamInvite from '../../../images/guides/team-invite.jpg';
import shotRoles from '../../../images/guides/roles.jpg';
import shotContactsExport from '../../../images/guides/contacts-export.jpg';
import shotWpPrivacyExport from '../../../images/guides/wp-privacy-export.jpg';
import shotApiKeys from '../../../images/guides/api-keys.jpg';
import shotWebhookNew from '../../../images/guides/webhook-new.jpg';
import shotAiConnect from '../../../images/guides/ai-connect.jpg';
import shotAiPrompt from '../../../images/guides/ai-prompt.jpg';
import shotPortalLogin from '../../../images/guides/portal-login.jpg';
import shotStaffOverview from '../../../images/guides/staff-overview.jpg';
import shotStaffRequests from '../../../images/guides/staff-requests.jpg';
import shotPortalHeader from '../../../images/guides/portal-header.jpg';
import shotStaffAppointment from '../../../images/guides/staff-appointment.jpg';
import shotAppointmentMeetingLink from '../../../images/guides/appointment-meeting-link.jpg';
import shotStaffCalendar from '../../../images/guides/staff-calendar.jpg';
import shotStaffContacts from '../../../images/guides/staff-contacts.jpg';
import shotStaffContact from '../../../images/guides/staff-contact.jpg';
import shotStaffHours from '../../../images/guides/staff-hours.jpg';
import shotStaffTimeoff from '../../../images/guides/staff-timeoff.jpg';

export default {
	'contacts-list': {
		src: shotContactsList,
		...{
			width: 1072,
			height: 225,
			marks: {
				import: [ 63.9, 18, 10.3, 19.6 ],
				export: [ 75.1, 18, 7.3, 19.6 ],
			},
		},
	},
	'import-file': {
		src: shotImportFile,
		...{
			width: 1072,
			height: 464,
			marks: { file: [ 7.2, 49.1, 86.8, 20.8 ] },
		},
	},
	'import-map': {
		src: shotImportMap,
		...{
			width: 1072,
			height: 772,
			marks: {
				saveas: [ 74.3, 40.5, 21, 5.2 ],
				next: [ 89.6, 86.3, 6.7, 5.7 ],
			},
		},
	},
	'import-existing': {
		src: shotImportExisting,
		...{
			width: 1072,
			height: 575,
			marks: {
				choices: [ 4.9, 35.3, 91.4, 39.3 ],
				tag: [ 4.9, 58.5, 91.4, 16.1 ],
				import: [ 83.7, 81.6, 12.6, 7.7 ],
			},
		},
	},
	'import-done': {
		src: shotImportDone,
		...{
			width: 1072,
			height: 482,
			marks: {
				result: [ 6.3, 41.5, 88.4, 4 ],
				problems: [ 71.9, 61.8, 22, 9.1 ],
			},
		},
	},
	'forms-new': {
		src: shotFormsNew,
		...{
			width: 1072,
			height: 368,
			marks: {
				blank: [ 7.2, 57.1, 17.4, 4.9 ],
				templates: [ 30.3, 57.1, 17.4, 4.9 ],
			},
		},
	},
	'form-fields': {
		src: shotFormFields,
		...{
			width: 1072,
			height: 1029,
			marks: {
				name: [ 4.9, 7.8, 50.4, 8 ],
				tabs: [ 4.9, 18.1, 91.4, 4.5 ],
				add: [ 4.9, 27.2, 21.5, 66.7 ],
				newfield: [ 4.9, 78.2, 11, 4.3 ],
				consent: [ 4.9, 91.2, 13.5, 2.8 ],
				save: [ 78.8, 11.5, 12.5, 4.3 ],
			},
		},
	},
	'form-after': {
		src: shotFormAfter,
		...{
			width: 1072,
			height: 599,
			marks: {
				button: [ 4.9, 46.8, 59.7, 15.4 ],
				after: [ 4.9, 69.2, 59.7, 7.4 ],
			},
		},
	},
	'form-privacy': {
		src: shotFormPrivacy,
		...{
			width: 1072,
			height: 724,
			marks: {
				contacts: [ 4.9, 36.4, 59.7, 2.7 ],
				notify: [ 4.9, 73.7, 59.7, 12.8 ],
			},
		},
	},
	'form-embed': {
		src: shotFormEmbed,
		...{
			width: 1072,
			height: 634,
			marks: {
				add: [ 51, 83.3, 13.6, 6.9 ],
				shortcode: [ 4.9, 48.3, 59.7, 5.4 ],
				block: [ 4.9, 61.7, 59.7, 3.1 ],
				pages: [ 4.9, 69.5, 59.7, 2.9 ],
			},
		},
	},
	'form-add-page': {
		src: shotFormAddPage,
		...{
			width: 700,
			height: 349,
			marks: {
				new: [ 9.1, 25.2, 54, 11 ],
				existing: [ 9.1, 38.5, 85.7, 11 ],
				confirm: [ 66.6, 77.1, 28.3, 12.6 ],
			},
		},
	},
	'services-website': {
		src: shotServicesWebsite,
		...{
			width: 1072,
			height: 811,
			marks: {
				choose: [ 7.2, 59, 26.6, 4.9 ],
				add: [ 48.6, 66.9, 13.6, 5.4 ],
				shortcode: [ 7.2, 78.5, 55, 4.2 ],
				separate: [ 7.2, 37.6, 14.8, 2 ],
			},
		},
	},
	'portal-booking-page': {
		src: shotPortalBookingPage,
		...{
			width: 774,
			height: 153,
			marks: { own: [ 8.4, 51.9, 86.8, 23.9 ] },
		},
	},
	'settings-booking': {
		src: shotSettingsBooking,
		...{
			width: 1072,
			height: 608,
			marks: { times: [ 26.3, 26.7, 70, 50.2 ] },
		},
	},
	'services-list': {
		src: shotServicesList,
		...{
			width: 1072,
			height: 284,
			marks: {
				new: [ 83.7, 10.6, 12.5, 15.5 ],
				tabs: [ 4.9, 34.5, 91.4, 16.2 ],
			},
		},
	},
	'service-form': {
		src: shotServiceForm,
		...{
			width: 629,
			height: 907,
			marks: {
				name: [ 5.9, 8.7, 42.5, 7.3 ],
				duration: [ 5.9, 63.3, 42.5, 7.3 ],
				confirm: [ 4.9, 82.6, 40.8, 2 ],
			},
		},
	},
	'service-form-team': {
		src: shotServiceFormTeam,
		...{
			width: 629,
			height: 491,
			marks: {
				who: [ 4.9, 9.8, 32.6, 3.7 ],
				online: [ 10.3, 56.5, 18.1, 3.7 ],
				save: [ 74.4, 83.5, 19.7, 9 ],
			},
		},
	},
	'team-hours': {
		src: shotTeamHours,
		...{
			width: 1072,
			height: 1573,
			marks: {
				name: [ 42.1, 14.9, 51.8, 4.2 ],
				role: [ 42.1, 30.9, 51.8, 4.2 ],
				add: [ 78.5, 50.6, 7.7, 1 ],
				copy: [ 49.3, 88.3, 27.4, 2.8 ],
				save: [ 77.6, 88.3, 16.3, 2.8 ],
				closed: [ 67, 1.9, 10.6, 2.8 ],
				invite: [ 78.5, 1.9, 17.8, 2.8 ],
			},
		},
	},
	'team-meeting-link': {
		src: shotTeamMeetingLink,
		...{
			width: 629,
			height: 250,
			marks: {
				link: [ 5.9, 31.6, 88.2, 26.4 ],
			},
		},
	},
	'team-invite': {
		src: shotTeamInvite,
		...{
			width: 424,
			height: 412,
			marks: {
				name: [ 8.5, 21.4, 83, 16.1 ],
				email: [ 8.5, 41.1, 83, 16.1 ],
				invite: [ 73, 80.6, 18.5, 10.7 ],
			},
		},
	},
	roles: {
		src: shotRoles,
		...{
			width: 1072,
			height: 712,
			marks: {
				see: [ 26.3, 19.7, 70, 52.1 ],
				can: [ 28.6, 77.8, 17.6, 2.6 ],
			},
		},
	},
	'contacts-export': {
		src: shotContactsExport,
		...{
			width: 424,
			height: 280,
			marks: {
				separator: [ 8.5, 47.7, 35.2, 6.5 ],
				download: [ 58.3, 71.4, 33.2, 15.7 ],
			},
		},
	},
	'wp-privacy-export': {
		src: shotWpPrivacyExport,
		...{
			width: 1262,
			height: 481,
			marks: {
				email: [ 18.4, 34.9, 27.7, 8.3 ],
				send: [ 1, 62.6, 9.5, 8.3 ],
			},
		},
	},
	'api-keys': {
		src: shotApiKeys,
		...{
			width: 1072,
			height: 626,
			marks: {
				new: [ 77.5, 70.6, 16.4, 7 ],
				address: [ 28.6, 32.1, 18.7, 8.8 ],
			},
		},
	},
	'webhook-new': {
		src: shotWebhookNew,
		...{
			width: 1072,
			height: 906,
			marks: {
				address: [ 62.2, 22, 31.7, 7.3 ],
				events: [ 28.1, 31.1, 11.9, 2 ],
				create: [ 79.8, 85.5, 14.2, 4.9 ],
			},
		},
	},
	'ai-connect': {
		src: shotAiConnect,
		...{
			width: 774,
			height: 662,
			marks: {
				tabs: [ 4.8, 12, 90.4, 7 ],
				make: [ 4.8, 81.2, 17, 6.7 ],
			},
		},
	},
	'ai-prompt': {
		src: shotAiPrompt,
		...{
			width: 774,
			height: 631,
			marks: {
				text: [ 47.6, 23.6, 47.6, 43.4 ],
				copy: [ 47.6, 70.8, 8.7, 7 ],
			},
		},
	},
	'portal-login': {
		src: shotPortalLogin,
		...{
			width: 344,
			height: 513,
			marks: {
				user: [ 10.8, 42.7, 78.5, 7.8 ],
				password: [ 10.8, 58.3, 78.5, 7.8 ],
				lost: [ 10.5, 87.1, 36.2, 3.1 ],
				signin: [ 68.4, 69.2, 20.8, 7.8 ],
			},
		},
	},
	'staff-overview': {
		src: shotStaffOverview,
		...{
			width: 1232,
			height: 602,
			marks: {
				requests: [ 27.7, 21.8, 22.2, 19.1 ],
				confirm: [ 66.6, 69.4, 7.7, 7.3 ],
				suggest: [ 74.9, 69.4, 14.7, 7.3 ],
			},
		},
	},
	'staff-requests': {
		src: shotStaffRequests,
		...{
			width: 1232,
			height: 377,
			marks: {
				confirm: [ 5.4, 51.2, 7.7, 11.7 ],
				suggest: [ 13.8, 51.2, 14.7, 11.7 ],
			},
		},
	},
	'portal-header': {
		src: shotPortalHeader,
		...{
			width: 1440,
			height: 72,
			marks: { signout: [ 94, 29.9, 4, 22.2 ] },
		},
	},
	'staff-appointment': {
		src: shotStaffAppointment,
		...{
			width: 344,
			height: 553,
			marks: {
				confirm: [ 9.6, 51.9, 73.6, 8 ],
				decline: [ 63.8, 61.3, 24.6, 8 ],
				move: [ 9.6, 61.3, 51.9, 8 ],
				note: [ 9.6, 71.8, 36.7, 2.9 ],
			},
		},
	},
	'appointment-meeting-link': {
		src: shotAppointmentMeetingLink,
		...{
			width: 344,
			height: 594,
			marks: {
				link: [ 9.6, 59.3, 80.8, 17.2 ],
			},
		},
	},
	'staff-calendar': {
		src: shotStaffCalendar,
		...{
			width: 1232,
			height: 226,
			marks: {
				views: [ 45.6, 19.5, 5.2, 17.7 ],
				today: [ 75.7, 18.6, 6, 19.5 ],
				add: [ 82.5, 18.6, 14.2, 19.5 ],
			},
		},
	},
	'staff-contacts': {
		src: shotStaffContacts,
		...{
			width: 1232,
			height: 310,
			marks: {
				search: [ 7.1, 42.6, 23.9, 12.3 ],
				add: [ 85.6, 16.9, 11.2, 14.2 ],
			},
		},
	},
	'staff-contact': {
		src: shotStaffContact,
		...{
			width: 1232,
			height: 504,
			marks: {
				edit: [ 77.3, 20.8, 4.9, 8.7 ],
				book: [ 83.1, 20.8, 13.7, 8.7 ],
				note: [ 41.1, 56.3, 53.6, 15.9 ],
			},
		},
	},
	'staff-hours': {
		src: shotStaffHours,
		...{
			width: 1232,
			height: 797,
			marks: {
				add: [ 51.5, 16.1, 6.7, 2 ],
				save: [ 80.5, 76.9, 14.2, 5.5 ],
			},
		},
	},
	'staff-timeoff': {
		src: shotStaffTimeoff,
		...{
			width: 736,
			height: 479,
			marks: {
				from: [ 5, 25.7, 43.6, 13.4 ],
				type: [ 5, 64.7, 43.6, 13.4 ],
				add: [ 86.6, 83.1, 8.4, 9.2 ],
			},
		},
	},
};
