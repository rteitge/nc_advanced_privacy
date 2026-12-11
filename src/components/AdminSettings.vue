<template>
	<NcSettingsSection :name="t('nc_advanced_privacy', 'Advanced Privacy')"
		:description="t('nc_advanced_privacy', 'Hide the email addresses of accounts in the sharing dialog, in autocompletion and in the contacts menu. Accounts can then no longer be found by their email address either.')">
		<NcCheckboxRadioSwitch v-model="hideEmails"
			type="switch"
			:loading="saving"
			@update:model-value="save">
			{{ t('nc_advanced_privacy', 'Hide email addresses in search') }}
		</NcCheckboxRadioSwitch>

		<div v-if="hideEmails" class="exempt-groups">
			<label for="nc-advanced-privacy-exempt-groups">
				{{ t('nc_advanced_privacy', 'Groups that can still see email addresses') }}
			</label>
			<NcSelect v-model="exemptGroups"
				input-id="nc-advanced-privacy-exempt-groups"
				:options="groupOptions"
				:loading="loadingGroups"
				:filterable="false"
				:multiple="true"
				:close-on-select="false"
				label="displayname"
				:placeholder="t('nc_advanced_privacy', 'Select groups')"
				@search="searchGroups"
				@update:model-value="save" />
		</div>
	</NcSettingsSection>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'

const initial = loadState('nc_advanced_privacy', 'admin-settings', { hideEmails: false, exemptGroups: [] })

const hideEmails = ref(initial.hideEmails)
const exemptGroups = ref(initial.exemptGroups)
const groupOptions = ref([])
const loadingGroups = ref(false)
const saving = ref(false)

let searchTimeout = null

async function loadGroups(search = '') {
	loadingGroups.value = true
	try {
		const { data } = await axios.get(generateOcsUrl('cloud/groups/details'), {
			params: { search, limit: 20 },
		})
		groupOptions.value = data.ocs.data.groups.map((group) => ({
			id: group.id,
			displayname: group.displayname || group.id,
		}))
	} catch (error) {
		console.error(error)
		showError(t('nc_advanced_privacy', 'Could not load groups'))
	} finally {
		loadingGroups.value = false
	}
}

function searchGroups(query) {
	clearTimeout(searchTimeout)
	searchTimeout = setTimeout(() => loadGroups(query), 300)
}

async function save() {
	saving.value = true
	try {
		await axios.put(generateUrl('/apps/nc_advanced_privacy/settings'), {
			hideEmails: hideEmails.value,
			exemptGroups: exemptGroups.value.map((group) => group.id),
		})
		showSuccess(t('nc_advanced_privacy', 'Settings saved'))
	} catch (error) {
		console.error(error)
		showError(t('nc_advanced_privacy', 'Could not save settings'))
	} finally {
		saving.value = false
	}
}

onMounted(() => loadGroups())
</script>

<style scoped>
.exempt-groups {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-top: 12px;
	max-width: 400px;
}
</style>
