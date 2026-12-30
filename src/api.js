import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'

const url = (path) => generateOcsUrl('apps/pastes/api/v1' + path)
const data = (res) => res.data.ocs.data

export const api = {
	list: () => axios.get(url('/pastes')).then(data),
	get: (id) => axios.get(url(`/pastes/${id}`)).then(data),
	create: (body) => axios.post(url('/pastes'), body).then(data),
	update: (id, body) => axios.put(url(`/pastes/${id}`), body).then(data),
	remove: (id) => axios.delete(url(`/pastes/${id}`)).then(data),
	search: (q) => axios.get(url('/search'), { params: { q } }).then(data),
	peek: (token) => axios.get(url(`/view/${token}`)).then(data),
	open: (token, password = '') => axios.post(url(`/view/${token}`), { password }).then(data),
}

/** The server's message for a failed request, or a generic one. */
export function errorMessage(e, fallback) {
	if (e?.response?.status === 429) {
		return t('pastes', 'Too many attempts. Wait a minute and try again.')
	}
	return e?.response?.data?.ocs?.data?.message || fallback
}

const base = loadState('pastes', 'linkBase', '') || (window.location.origin + generateUrl('/apps/pastes'))
export const pasteLink = (token) => `${base}/s/${token}`
export const rawLink = (token) => `${base}/raw/${token}`

export const VISIBILITY_LABELS = {
	private: t('pastes', 'Private'),
	restricted: t('pastes', 'Specific people'),
	password: t('pastes', 'Password'),
	public: t('pastes', 'Public'),
}
