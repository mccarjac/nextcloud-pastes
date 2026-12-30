<template>
	<form v-if="ready" class="editor" @submit.prevent="save">
		<h2>{{ id ? t('pastes', 'Edit paste') : t('pastes', 'New paste') }}</h2>
		<NcTextField v-model="title" :label="t('pastes', 'Title (optional)')" maxlength="255" />
		<textarea v-model="content"
			class="content"
			:aria-label="t('pastes', 'Content')"
			:placeholder="t('pastes', 'Paste text or code here')"
			spellcheck="false"
			rows="18" />
		<div class="row">
			<NcSelect v-model="language"
				:input-label="t('pastes', 'Language')"
				:options="LANGUAGES"
				:clearable="false"
				label="label" />
			<NcSelect v-model="expires"
				:input-label="t('pastes', 'Expires')"
				:options="expiryOptions"
				:clearable="false"
				label="label" />
		</div>
		<fieldset>
			<legend>{{ t('pastes', 'Who can open it') }}</legend>
			<NcCheckboxRadioSwitch v-for="(hint, key) in visibilities"
				:key="key"
				v-model="visibility"
				:value="key"
				type="radio"
				name="visibility">
				{{ VISIBILITY_LABELS[key] }} <span class="hint">{{ hint }}</span>
			</NcCheckboxRadioSwitch>
		</fieldset>
		<NcSelect v-if="visibility === 'restricted'"
			v-model="shares"
			class="wide"
			:input-label="t('pastes', 'Users and groups')"
			:placeholder="t('pastes', 'Search…')"
			:options="results"
			:filterable="false"
			:loading="searching"
			multiple
			keep-open
			label="displayName"
			:get-option-key="shareKey"
			@search="search">
			<template #option="o">
				{{ shareLabel(o) }}
			</template>
			<template #selected-option="o">
				{{ shareLabel(o) }}
			</template>
		</NcSelect>
		<NcPasswordField v-if="visibility === 'password'"
			v-model="password"
			class="wide"
			:label="hasPassword ? t('pastes', 'New password (leave empty to keep the current one)') : t('pastes', 'Password')"
			autocomplete="new-password" />
		<NcCheckboxRadioSwitch v-if="visibility !== 'private'" v-model="burn" type="switch">
			{{ t('pastes', 'Burn after reading') }}
			<span class="hint">{{ t('pastes', 'Deleted once someone other than you opens it') }}</span>
		</NcCheckboxRadioSwitch>
		<div class="button-row">
			<NcButton type="submit" variant="primary" :disabled="!valid || saving">
				{{ id ? t('pastes', 'Save') : t('pastes', 'Create paste') }}
			</NcButton>
			<NcButton v-if="id" @click="emit('cancel')">
				{{ t('pastes', 'Cancel') }}
			</NcButton>
		</div>
	</form>
	<NcLoadingIcon v-else :size="44" />
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { api, errorMessage, VISIBILITY_LABELS } from '../api.js'
import { LANGUAGES } from '../highlight.js'

const props = defineProps({ id: { type: [Number, String], default: null } })
const emit = defineEmits(['saved', 'cancel'])

const visibilities = {
	private: t('pastes', 'Only you'),
	restricted: t('pastes', 'Users and groups you pick, after signing in'),
	password: t('pastes', 'Anyone with the link and the password'),
	public: t('pastes', 'Anyone with the link'),
}
const expiryOptions = [
	...(props.id ? [{ id: '', label: t('pastes', 'Keep current') }] : []),
	{ id: 'never', label: t('pastes', 'Never') },
	{ id: '1h', label: t('pastes', 'In 1 hour') },
	{ id: '1d', label: t('pastes', 'In 1 day') },
	{ id: '1w', label: t('pastes', 'In 1 week') },
	{ id: '1m', label: t('pastes', 'In 1 month') },
]

const ready = ref(!props.id)
const saving = ref(false)
const title = ref('')
const content = ref('')
const language = ref(LANGUAGES[0])
const expires = ref(expiryOptions[0])
const visibility = ref('private')
const password = ref('')
const hasPassword = ref(false)
const shares = ref([])
const burn = ref(false)

const valid = computed(() => content.value.trim() !== ''
	&& (visibility.value !== 'restricted' || shares.value.length > 0)
	&& (visibility.value !== 'password' || password.value !== '' || hasPassword.value))

onMounted(async () => {
	if (!props.id) {
		return
	}
	try {
		const p = await api.get(props.id)
		title.value = p.title
		content.value = p.content
		language.value = LANGUAGES.find((l) => l.id === p.language) ?? LANGUAGES[0]
		visibility.value = p.visibility
		hasPassword.value = p.hasPassword
		shares.value = p.shares
		burn.value = p.burn
		ready.value = true
	} catch (e) {
		showError(errorMessage(e, t('pastes', 'Could not load the paste')))
		emit('cancel')
	}
})

const results = ref([])
const searching = ref(false)
const shareKey = (o) => `${o.type}:${o.with}`
const shareLabel = (o) => (o.type === 'group' ? t('pastes', '{name} (group)', { name: o.displayName }, undefined, { escape: false }) : o.displayName)
let timer = null
let latest = 0
function search(q) {
	clearTimeout(timer)
	timer = setTimeout(async () => {
		const n = ++latest
		searching.value = true
		try {
			const found = await api.search(q)
			if (n === latest) {
				const picked = new Set(shares.value.map(shareKey))
				results.value = found.filter((o) => !picked.has(shareKey(o)))
			}
		} catch (e) {
			results.value = []
		} finally {
			searching.value = false
		}
	}, 250)
}
onMounted(() => search(''))

async function save() {
	if (!valid.value || saving.value) {
		return
	}
	saving.value = true
	const body = {
		title: title.value,
		content: content.value,
		language: language.value.id,
		visibility: visibility.value,
		expires: expires.value.id,
		burn: burn.value && visibility.value !== 'private',
		password: visibility.value === 'password' ? password.value : '',
		shares: visibility.value === 'restricted' ? shares.value.map((s) => ({ type: s.type, with: s.with })) : [],
	}
	try {
		emit('saved', await (props.id ? api.update(props.id, body) : api.create(body)))
	} catch (e) {
		showError(errorMessage(e, t('pastes', 'Could not save the paste')))
	} finally {
		saving.value = false
	}
}
</script>

<style scoped lang="scss">
.editor {
	display: flex;
	flex-direction: column;
	gap: 12px;

	h2 {
		margin: 0;
	}
}

.content {
	width: 100%;
	margin: 0;
	resize: vertical;
	font-family: var(--font-face-monospace, monospace);
	font-size: 13px;
	line-height: 1.5;
	tab-size: 4;
	white-space: pre;
	overflow-x: auto;
}

.row,
.button-row {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.wide {
	max-width: 520px;
}

.hint {
	color: var(--color-text-maxcontrast);
	margin-inline-start: 6px;
}
</style>
