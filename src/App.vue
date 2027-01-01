<template>
	<NcContent app-name="pastes">
		<NcAppNavigation :aria-label="t('pastes', 'Pastes')">
			<template #list>
				<NcAppNavigationNew :text="t('pastes', 'New paste')" @click="startNew">
					<template #icon>
						<Plus :size="20" />
					</template>
				</NcAppNavigationNew>
				<template v-for="group in groups" :key="group.name">
					<NcAppNavigationCaption v-if="group.items.length" :name="group.name" />
					<NcAppNavigationItem v-for="item in group.items"
						:key="item.id"
						:name="item.title || t('pastes', 'Untitled')"
						:title="VISIBILITY_LABELS[item.visibility]"
						:active="!showSupport && item.token === token"
						:href="'#/' + item.token">
						<template #icon>
							<component :is="ICONS[item.visibility]" :size="20" />
						</template>
					</NcAppNavigationItem>
				</template>
			</template>
			<template #footer>
				<ul class="nav-footer">
					<NcAppNavigationItem :name="t('pastes', 'Support the project')"
						:active="showSupport"
						href="#/support">
						<template #icon>
							<HeartOutline :size="20" />
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<SupportView v-if="showSupport" />
			<!-- Only hidden, so that an unsaved paste is still there afterwards. -->
			<div v-show="!showSupport" class="page">
				<PasteEditor v-if="!token" :key="'new' + draft" @saved="onSaved" />
				<PasteEditor v-else-if="editing && ownedId"
					:id="ownedId"
					:key="'edit' + ownedId"
					@saved="onSaved"
					@cancel="go('/' + token)" />
				<template v-else-if="!editing || !loading">
					<div v-if="ownedId" class="link">
						<input :value="pasteLink(token)"
							:aria-label="t('pastes', 'Link')"
							readonly
							@focus="$event.target.select()">
						<NcButton @click="copyLink">
							<template #icon>
								<LinkVariant :size="20" />
							</template>
							{{ t('pastes', 'Copy link') }}
						</NcButton>
					</div>
					<PasteReader :key="token" :token="token" @burned="refresh">
						<template #actions="{ paste }">
							<template v-if="paste.ownedId">
								<NcButton :href="`#/${token}/edit`">
									{{ t('pastes', 'Edit') }}
								</NcButton>
								<NcButton variant="error" @click="confirming = true">
									{{ t('pastes', 'Delete') }}
								</NcButton>
							</template>
						</template>
					</PasteReader>
				</template>
			</div>
		</NcAppContent>

		<NcDialog v-if="confirming"
			:open="true"
			:name="t('pastes', 'Delete this paste?')"
			:message="t('pastes', 'Its link stops working. This cannot be undone.')"
			:buttons="deleteButtons"
			@closing="confirming = false" />
	</NcContent>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationNew from '@nextcloud/vue/components/NcAppNavigationNew'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import Earth from 'vue-material-design-icons/Earth.vue'
import HeartOutline from 'vue-material-design-icons/HeartOutline.vue'
import KeyVariant from 'vue-material-design-icons/KeyVariant.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import Lock from 'vue-material-design-icons/Lock.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import PasteEditor from './components/PasteEditor.vue'
import PasteReader from './components/PasteReader.vue'
import SupportView from './components/SupportView.vue'
import { api, errorMessage, pasteLink, VISIBILITY_LABELS } from './api.js'

const ICONS = { private: Lock, restricted: AccountGroup, password: KeyVariant, public: Earth }

const lists = ref({ mine: [], shared: [] })
const loading = ref(true)
const token = ref(null)
const editing = ref(false)
const showSupport = ref(false)
const draft = ref(0)
const confirming = ref(false)

const groups = computed(() => [
	{ name: t('pastes', 'My pastes'), items: lists.value.mine },
	{ name: t('pastes', 'Shared with me'), items: lists.value.shared },
])
const ownedId = computed(() => lists.value.mine.find((p) => p.token === token.value)?.id ?? null)

// #/<token> shows a paste, #/<token>/edit edits it, anything else starts a new one.
// #/support shows the support page over whichever of these was open.
function readHash() {
	showSupport.value = window.location.hash === '#/support'
	if (showSupport.value) {
		return
	}
	const m = window.location.hash.match(/^#\/([A-Za-z0-9]+)(\/edit)?$/)
	token.value = m ? m[1] : null
	editing.value = !!m?.[2]
}
const go = (path) => {
	window.location.hash = '#' + path
}
function startNew() {
	// From the support page, this returns to an unsaved new paste instead of clearing it.
	if (!showSupport.value) {
		draft.value++
	}
	go('/')
}

async function refresh() {
	try {
		lists.value = await api.list()
	} catch (e) {
		showError(errorMessage(e, t('pastes', 'Could not load your pastes')))
	} finally {
		loading.value = false
	}
}

async function onSaved(paste) {
	await refresh()
	go('/' + paste.token)
}

async function copyLink() {
	try {
		await navigator.clipboard.writeText(pasteLink(token.value))
		showSuccess(t('pastes', 'Link copied'))
	} catch (e) {
		showError(t('pastes', 'Could not copy the link'))
	}
}

const deleteButtons = [
	{ label: t('pastes', 'Cancel'), callback: () => {} },
	{
		label: t('pastes', 'Delete'),
		variant: 'error',
		callback: async () => {
			try {
				await api.remove(ownedId.value)
				go('/')
				await refresh()
			} catch (e) {
				showError(errorMessage(e, t('pastes', 'Could not delete the paste')))
			}
		},
	},
]

onMounted(() => {
	readHash()
	window.addEventListener('hashchange', readHash)
	refresh()
})
onUnmounted(() => window.removeEventListener('hashchange', readHash))
</script>

<style scoped lang="scss">
.page {
	max-width: 1100px;
	margin: 0 auto;
	padding: 56px 20px 60px;
}

.nav-footer {
	padding: var(--app-navigation-padding, 8px);
}

.link {
	display: flex;
	gap: 8px;
	margin-bottom: 16px;

	input {
		flex: 1;
		max-width: 480px;
	}
}
</style>
