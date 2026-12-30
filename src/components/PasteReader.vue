<template>
	<div class="reader">
		<NcLoadingIcon v-if="state === 'loading'" :size="44" />
		<NcEmptyContent v-else-if="state === 'error'"
			:name="t('pastes', 'This paste is not available')"
			:description="error" />
		<form v-else-if="state === 'password'" class="gate" @submit.prevent="open">
			<h2>{{ t('pastes', 'This paste is protected by a password') }}</h2>
			<p v-if="burn">
				{{ t('pastes', 'It can be read only once. It is deleted as soon as you open it.') }}
			</p>
			<NcPasswordField v-model="password"
				:label="t('pastes', 'Password')"
				:error="!!error"
				:helper-text="error"
				autocomplete="off"
				autofocus />
			<NcButton type="submit" variant="primary" :disabled="!password || busy">
				{{ t('pastes', 'Open') }}
			</NcButton>
		</form>
		<div v-else-if="state === 'confirm'" class="gate">
			<h2>{{ t('pastes', 'This paste can be read only once') }}</h2>
			<p>{{ t('pastes', 'It is deleted as soon as you reveal it.') }}</p>
			<NcNoteCard v-if="error" type="error" :text="error" />
			<NcButton variant="primary" :disabled="busy" @click="open">
				{{ t('pastes', 'Reveal') }}
			</NcButton>
		</div>
		<template v-else>
			<NcNoteCard v-if="paste.burned" type="warning">
				{{ t('pastes', 'This paste has been deleted. Copy it now if you need it: it is gone when you leave this page.') }}
			</NcNoteCard>
			<PasteBody :paste="paste" :token="token">
				<template #actions>
					<slot name="actions" :paste="paste" />
				</template>
			</PasteBody>
		</template>
	</div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import PasteBody from './PasteBody.vue'
import { api, errorMessage } from '../api.js'

const props = defineProps({ token: { type: String, required: true } })
const emit = defineEmits(['burned'])

const state = ref('loading')
const paste = ref(null)
const burn = ref(false)
const password = ref('')
const error = ref('')
const busy = ref(false)

function show(res) {
	burn.value = !!res.burn
	paste.value = res.paste ?? null
	state.value = res.state
}

onMounted(async () => {
	try {
		show(await api.peek(props.token))
	} catch (e) {
		error.value = e?.response?.status === 404
			? t('pastes', 'It may have expired, been deleted, or not be shared with you.')
			: errorMessage(e, t('pastes', 'Could not load the paste'))
		state.value = 'error'
	}
})

async function open() {
	busy.value = true
	error.value = ''
	try {
		show(await api.open(props.token, password.value))
		if (paste.value.burned) {
			emit('burned')
		}
	} catch (e) {
		error.value = errorMessage(e, t('pastes', 'Could not open the paste'))
		if (e?.response?.status === 404) {
			state.value = 'error'
		}
	} finally {
		busy.value = false
	}
}
</script>

<style scoped lang="scss">
.gate {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 420px;
	margin: 10vh auto;

	h2 {
		margin: 0;
	}
}
</style>
