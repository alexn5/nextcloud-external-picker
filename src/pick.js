import axios from '@nextcloud/axios'
import { getFilePickerBuilder } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

const { origin, mimetypes, multiple } = loadState('external_picker', 'request')
const page = document.getElementById('external-picker')

function show(text) {
	page.textContent = text
}

function reply(message) {
	window.opener.postMessage(message, origin)
	window.close()
}

async function pickFiles() {
	const site = { site: new URL(origin).host }
	const title = multiple
		? t('external_picker', 'Choose files to send to {site}', site)
		: t('external_picker', 'Choose a file to send to {site}', site)
	const picker = getFilePickerBuilder(title)
		.setMultiSelect(multiple)
		.setMimeTypeFilter(mimetypes)
		.setNoMenu(true)
		.setButtonFactory((selected) => [{
			label: t('external_picker', 'Choose'),
			variant: 'primary',
			disabled: selected.length === 0,
			callback: () => {},
		}])
		.build()
	try {
		return await picker.pickNodes()
	} catch {
		return null
	}
}

async function main() {
	if (!window.opener) {
		show(t('external_picker', 'Open this from a website.'))
		return
	}
	const nodes = await pickFiles()
	if (!nodes) {
		reply({ type: 'external-picker:cancel' })
		return
	}
	show(t('external_picker', 'Sending …'))
	try {
		const { data } = await axios.post(generateUrl('/apps/external_picker/tickets'), {
			origin,
			fileIds: nodes.map((node) => node.fileid),
		})
		reply({ type: 'external-picker:files', files: data.files })
	} catch {
		reply({ type: 'external-picker:error' })
	}
}

main()
