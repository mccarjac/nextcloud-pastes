<template>
	<div class="public-paste">
		<PasteReader :token="token">
			<template #actions="{ paste }">
				<NcButton v-if="paste.ownedId" :href="generateUrl('/apps/pastes/') + '#/' + token">
					{{ t('pastes', 'Manage') }}
				</NcButton>
			</template>
		</PasteReader>
	</div>
</template>

<script setup>
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import PasteReader from './components/PasteReader.vue'

const token = loadState('pastes', 'token')
</script>

<style scoped lang="scss">
:global(#pastes) {
	width: 100%;
}

.public-paste {
	margin: 20px auto 80px;
	padding: 20px 24px;
	width: min(1100px, calc(100% - 24px));
	box-sizing: border-box;
	color: var(--color-main-text);
	background: var(--color-main-background);
	border-radius: var(--border-radius-container-large, 12px);
}
</style>
