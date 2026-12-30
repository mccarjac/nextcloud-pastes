import hljs from 'highlight.js/lib/common'
import { t } from '@nextcloud/l10n'

// Beyond this, highlighting would freeze the page; show plain text instead.
const MAX_HIGHLIGHT = 200_000
const DETECT_SAMPLE = 10_000

export const LANGUAGES = [
	{ id: '', label: t('pastes', 'Detect automatically') },
	{ id: 'plaintext', label: t('pastes', 'Plain text') },
	...hljs.listLanguages()
		.filter((id) => id !== 'plaintext')
		.map((id) => ({ id, label: hljs.getLanguage(id).name }))
		.sort((a, b) => a.label.localeCompare(b.label)),
]

export const languageLabel = (id) => LANGUAGES.find((l) => l.id === id)?.label ?? id

/** @return {{html: string|null, language: string}} html is escaped by highlight.js; null means show the text as is */
export function highlight(content, language) {
	let lang = language
	if (lang === '') {
		const guess = hljs.highlightAuto(content.slice(0, DETECT_SAMPLE))
		lang = guess.relevance >= 5 ? guess.language : 'plaintext'
	}
	if (lang === 'plaintext' || !hljs.getLanguage(lang) || content.length > MAX_HIGHLIGHT) {
		return { html: null, language: lang }
	}
	return { html: hljs.highlight(content, { language: lang, ignoreIllegals: true }).value, language: lang }
}
