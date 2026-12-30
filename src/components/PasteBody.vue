<template>
	<article class="paste">
		<header>
			<h2 v-if="paste.title">
				{{ paste.title }}
			</h2>
			<p class="meta">
				<span v-for="(m, i) in meta" :key="i">{{ m }}</span>
			</p>
			<div class="button-row">
				<NcButton v-if="isMarkdown" @click="rendered = !rendered">
					{{ rendered ? t('pastes', 'Show source') : t('pastes', 'Show rendered') }}
				</NcButton>
				<NcButton @click="copy(paste.content, t('pastes', 'Paste copied'))">
					<template #icon>
						<ContentCopy :size="20" />
					</template>
					{{ t('pastes', 'Copy') }}
				</NcButton>
				<NcButton @click="download">
					<template #icon>
						<Download :size="20" />
					</template>
					{{ t('pastes', 'Download') }}
				</NcButton>
				<NcButton @click="raw">
					{{ t('pastes', 'Raw') }}
				</NcButton>
				<slot name="actions" />
			</div>
		</header>
		<NcRichText v-if="isMarkdown && rendered"
			class="markdown"
			:text="paste.content"
			:autolink="false"
			use-extended-markdown />
		<div v-else class="code">
			<pre class="gutter" aria-hidden="true">{{ gutter }}</pre>
			<!-- eslint-disable-next-line vue/no-v-html : escaped by highlight.js -->
			<pre v-if="result.html !== null" class="source"><code v-html="result.html" /></pre>
			<pre v-else class="source"><code>{{ paste.content }}</code></pre>
		</div>
	</article>
</template>

<script setup>
import { computed, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import Download from 'vue-material-design-icons/Download.vue'
import { rawLink, VISIBILITY_LABELS } from '../api.js'
import { highlight, languageLabel } from '../highlight.js'

const props = defineProps({
	paste: { type: Object, required: true },
	token: { type: String, required: true },
})

const rendered = ref(true)
const result = computed(() => highlight(props.paste.content, props.paste.language))
// Only an explicit choice renders: detection takes any "# comment" or "- item" for Markdown.
const isMarkdown = computed(() => props.paste.language === 'markdown')
const gutter = computed(() => props.paste.content.replace(/\n$/, '').split('\n').map((_, i) => i + 1).join('\n'))

const date = (s) => new Date(s * 1000).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
const meta = computed(() => {
	const p = props.paste
	return [
		p.visibility && VISIBILITY_LABELS[p.visibility],
		p.ownerName && t('pastes', 'By {name}', { name: p.ownerName }, undefined, { escape: false }),
		date(p.createdAt),
		p.updatedAt > p.createdAt && t('pastes', 'Edited {date}', { date: date(p.updatedAt) }, undefined, { escape: false }),
		languageLabel(result.value.language),
		p.expiresAt && t('pastes', 'Expires {date}', { date: date(p.expiresAt) }, undefined, { escape: false }),
		p.burn && !p.burned && t('pastes', 'Burns after reading'),
	].filter(Boolean)
})

async function copy(text, message) {
	try {
		await navigator.clipboard.writeText(text)
		showSuccess(message)
	} catch (e) {
		showError(t('pastes', 'Could not copy'))
	}
}

const blobUrl = () => URL.createObjectURL(new Blob([props.paste.content], { type: 'text/plain;charset=utf-8' }))

function download() {
	const a = document.createElement('a')
	a.href = blobUrl()
	a.download = (props.paste.title || 'paste').replace(/[^\p{L}\p{N}._ -]+/gu, '_')
	if (!/\.\w+$/.test(a.download)) {
		a.download += props.paste.language === 'markdown' ? '.md' : '.txt'
	}
	a.click()
	setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}

// Password and burn pastes have no raw address, so their raw view is built here.
function raw() {
	window.open(props.paste.rawLink ? rawLink(props.token) : blobUrl(), '_blank', 'noopener')
}
</script>

<style scoped lang="scss">
@mixin dark {
	--hl-comment: #8b949e;
	--hl-keyword: #ff7b72;
	--hl-string: #a5d6ff;
	--hl-number: #79c0ff;
	--hl-title: #d2a8ff;
	--hl-name: #7ee787;
	--hl-builtin: #ffa657;
}

.paste {
	--hl-comment: #59636e;
	--hl-keyword: #cf222e;
	--hl-string: #0a3069;
	--hl-number: #0550ae;
	--hl-title: #6639ba;
	--hl-name: #116329;
	--hl-builtin: #953800;
}

:global(body[data-theme-dark] .paste),
:global(body[data-theme-dark-highcontrast] .paste) {
	@include dark;
}

@media (prefers-color-scheme: dark) {
	:global(body[data-theme-default] .paste) {
		@include dark;
	}
}

h2 {
	margin: 0 0 4px;
	overflow-wrap: anywhere;
}

.meta {
	color: var(--color-text-maxcontrast);

	span + span::before {
		content: ' · ';
		white-space: pre;
	}
}

.button-row {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 12px 0;
}

.code {
	display: flex;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background: var(--color-background-hover);
	overflow: hidden;

	pre {
		margin: 0;
		padding: 12px;
		font-family: var(--font-face-monospace, monospace);
		font-size: 13px;
		line-height: 1.5;
		white-space: pre;
		tab-size: 4;
	}

	code {
		font: inherit;
		background: none;
		padding: 0;
	}

	.gutter {
		flex: none;
		text-align: end;
		color: var(--color-text-maxcontrast);
		border-inline-end: 1px solid var(--color-border);
		user-select: none;
	}

	.source {
		flex: 1;
		min-width: 0;
		overflow-x: auto;
	}
}

.markdown {
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	overflow-wrap: anywhere;
}

.source {
	:deep(.hljs-comment), :deep(.hljs-quote), :deep(.hljs-meta) { color: var(--hl-comment); }
	:deep(.hljs-keyword), :deep(.hljs-selector-tag), :deep(.hljs-type), :deep(.hljs-deletion) { color: var(--hl-keyword); }
	:deep(.hljs-string), :deep(.hljs-regexp), :deep(.hljs-link) { color: var(--hl-string); }
	:deep(.hljs-number), :deep(.hljs-literal), :deep(.hljs-attr), :deep(.hljs-attribute), :deep(.hljs-variable) { color: var(--hl-number); }
	:deep(.hljs-title), :deep(.hljs-section) { color: var(--hl-title); }
	:deep(.hljs-name), :deep(.hljs-tag), :deep(.hljs-addition), :deep(.hljs-bullet) { color: var(--hl-name); }
	:deep(.hljs-built_in), :deep(.hljs-symbol), :deep(.hljs-params) { color: var(--hl-builtin); }
	:deep(.hljs-strong) { font-weight: bold; }
	:deep(.hljs-emphasis) { font-style: italic; }
}
</style>
