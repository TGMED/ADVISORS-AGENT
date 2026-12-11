<template>
    <section class="space-y-4" aria-labelledby="documents-heading">
        <!-- Heading and bulk actions -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 id="documents-heading" class="text-xl font-semibold flex items-center gap-2">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                Application Documents
                <span v-if="documents.length" class="text-sm font-normal text-muted-foreground">({{ documents.length }})</span>
            </h2>
            <div class="flex flex-wrap gap-2">
                <button v-if="canManage" type="button" @click="openPicker()"
                        class="px-3 py-2 text-sm rounded-lg bg-primary text-primary-foreground font-medium hover:bg-primary/90 flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Add documents
                </button>
                <button type="button" @click="downloadAll" :disabled="!downloadableCount || downloadingAll"
                        class="px-3 py-2 text-sm rounded-lg border border-border font-medium hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-2"
                        :title="downloadableCount ? `Download ${downloadableCount} file(s) as ${zipName}` : 'No files to download'">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    {{ downloadingAll ? 'Preparing zip…' : 'Download all (.zip)' }}
                </button>
            </div>
        </div>

        <!-- Notices -->
        <div v-if="notice" role="status"
             class="p-3 rounded-lg text-sm flex items-start justify-between gap-3"
             :class="notice.type === 'error' ? 'bg-red-500/10 border border-red-500/20 text-red-500' : 'bg-green-500/10 border border-green-500/20 text-green-600'">
            <span class="break-words">{{ notice.text }}</span>
            <button type="button" @click="notice = null" class="opacity-70 hover:opacity-100 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-current" aria-label="Dismiss message">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Compulsory documents for this application's study level -->
        <div v-if="checklist.length" class="space-y-2">
            <p class="text-sm text-muted-foreground">
                <template v-if="studyLevelLabel"><span class="font-medium text-foreground">{{ studyLevelLabel }}</span> application · </template>
                <span class="tabular-nums">{{ checklist.filter(item => item.count).length }}</span> of <span class="tabular-nums">{{ checklist.length }}</span> compulsory documents attached
            </p>
            <ul class="flex flex-wrap gap-2" aria-label="Compulsory documents">
                <li v-for="item in checklist" :key="item.value">
                    <component :is="canManage && !item.count ? 'button' : 'span'"
                               :type="canManage && !item.count ? 'button' : undefined"
                               @click="canManage && !item.count && openPicker(item.value)"
                               class="px-3 py-1.5 rounded-full text-xs font-medium border inline-flex items-center gap-1.5"
                               :class="item.count
                                   ? 'bg-green-500/10 border-green-500/30 text-green-700 dark:text-green-400'
                                   : 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-400' + (canManage ? ' hover:bg-amber-500/20 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500' : '')"
                               :title="item.count ? `${item.count} attached` : (canManage ? `Upload the ${item.label}` : 'Not uploaded yet')">
                        <svg v-if="item.count" class="size-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M2.5 6.5l2.5 2.5 4.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <svg v-else class="size-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="6" cy="6" r="4.25"/></svg>
                        {{ item.label }}<span class="sr-only">{{ item.count ? ' (attached)' : ' (missing)' }}</span>
                    </component>
                </li>
            </ul>
        </div>

        <!-- Upload panel -->
        <div v-if="canManage && staged.length" class="border border-primary/40 bg-primary/5 rounded-lg p-4 space-y-3">
            <p class="text-sm font-medium">Name the {{ staged.length === 1 ? 'file' : `${staged.length} files` }} before uploading</p>
            <div v-for="(item, idx) in staged" :key="item.key" class="grid grid-cols-1 sm:grid-cols-[1fr_12rem_12rem_auto] gap-2 items-center bg-card p-3 rounded-lg border border-border">
                <div class="min-w-0">
                    <p class="text-sm font-medium break-all">{{ item.file.name }}</p>
                    <p class="text-xs text-muted-foreground">{{ formatBytes(item.file.size) }}</p>
                </div>
                <select v-model="item.type" class="px-3 py-2 rounded-lg border border-border bg-background text-sm" :aria-label="`Document type for ${item.file.name}`">
                    <option v-for="type in requirements.types" :key="type.value" :value="type.value">{{ type.label }}</option>
                </select>
                <input v-model="item.label" type="text" maxlength="100"
                       :placeholder="item.type === 'other' ? 'Name, e.g. Bank Statement' : 'Custom name (optional)'"
                       class="px-3 py-2 rounded-lg border border-border bg-background text-sm" :aria-label="`Name for ${item.file.name}`"/>
                <button type="button" @click="staged.splice(idx, 1)" class="text-sm text-red-500 hover:underline justify-self-start sm:justify-self-end">Remove</button>
            </div>
            <div class="flex flex-col-reverse sm:flex-row justify-end gap-2">
                <button type="button" @click="staged = []" :disabled="uploading" class="px-4 py-2 text-sm rounded-lg border border-border hover:bg-muted">Cancel</button>
                <button type="button" @click="openPicker()" :disabled="uploading" class="px-4 py-2 text-sm rounded-lg border border-border hover:bg-muted">Add more files</button>
                <button type="button" @click="upload" :disabled="uploading" class="px-4 py-2 text-sm rounded-lg bg-primary text-primary-foreground font-medium hover:bg-primary/90 disabled:opacity-50">
                    {{ uploading ? 'Uploading…' : `Upload ${staged.length} document${staged.length === 1 ? '' : 's'}` }}
                </button>
            </div>
        </div>

        <!-- Drop zone (agents) -->
        <div v-if="canManage && !staged.length"
             class="border-2 border-dashed rounded-lg p-4 text-center text-sm text-muted-foreground cursor-pointer transition-colors"
             :class="dragOver ? 'border-primary bg-primary/5' : 'border-border hover:border-primary'"
             @click="openPicker()" @dragover.prevent="dragOver = true" @dragleave.prevent="dragOver = false" @drop.prevent="onDrop">
            Drop files here or click to add · PDF, Word, JPG, PNG · max 10MB each
        </div>

        <!-- Document list -->
        <div v-if="loading" class="p-4 text-sm text-muted-foreground">Loading documents…</div>
        <div v-else-if="loadError" class="p-4 rounded-lg bg-red-500/10 text-red-500 text-sm flex items-center justify-between gap-3">
            {{ loadError }}
            <button type="button" @click="load" class="underline">Retry</button>
        </div>
        <div v-else-if="!documents.length" class="text-muted-foreground p-4 bg-secondary/30 rounded-lg">No documents uploaded</div>

        <ul v-else class="space-y-3">
            <li v-for="(doc, idx) in documents" :key="doc.id"
                class="p-4 bg-secondary/50 rounded-lg border border-transparent"
                :class="{'border-red-500/30': !doc.file_exists}">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Name -->
                    <button type="button" class="flex items-center gap-3 min-w-0 text-left group" @click="preview(idx)"
                            :title="doc.file_exists ? 'Preview' : 'File missing'">
                        <span class="w-10 h-10 flex-shrink-0 rounded-lg flex items-center justify-center text-[10px] font-bold uppercase"
                              :class="extensionClass(doc.extension)">{{ doc.extension }}</span>
                        <span class="min-w-0">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-medium break-all group-hover:underline">{{ doc.display_name }}</span>
                                <span v-if="doc.type_label !== doc.display_name" class="text-[11px] px-2 py-0.5 rounded-full bg-primary/10 text-primary">{{ doc.type_label }}</span>
                                <span v-if="!doc.file_exists" class="text-[11px] px-2 py-0.5 rounded-full bg-red-500/15 text-red-500">File missing</span>
                            </span>
                            <span class="block text-xs text-muted-foreground break-all mt-0.5">
                                {{ doc.file_name }} · {{ formatBytes(doc.size) }}<span v-if="doc.uploaded_at"> · {{ formatDate(doc.uploaded_at) }}</span><span v-if="doc.uploaded_by"> by {{ doc.uploaded_by }}</span>
                            </span>
                        </span>
                    </button>

                    <!-- Actions -->
                    <div v-if="confirmDeleteId === doc.id" class="flex items-center gap-2 text-sm">
                        <span class="text-red-500">Delete this document?</span>
                        <button type="button" @click="remove(doc)" :disabled="busyId === doc.id" class="px-3 py-1.5 rounded bg-red-500 text-white font-medium hover:bg-red-600">
                            {{ busyId === doc.id ? 'Deleting…' : 'Delete' }}
                        </button>
                        <button type="button" @click="confirmDeleteId = null" class="px-3 py-1.5 rounded border border-border hover:bg-muted">Keep</button>
                    </div>
                    <div v-else class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="preview(idx)" :disabled="!doc.file_exists" :class="actionClass">Preview</button>
                        <button type="button" @click="download(doc)" :disabled="!doc.file_exists || busyId === doc.id" :class="actionClass">Download</button>
                        <template v-if="canManage">
                            <button type="button" @click="startEdit(doc)" :class="actionClass">Rename</button>
                            <button type="button" @click="startReplace(doc)" :disabled="busyId === doc.id" :class="actionClass">
                                {{ busyId === doc.id && replacingId === doc.id ? 'Replacing…' : 'Replace' }}
                            </button>
                            <button type="button" @click="confirmDeleteId = doc.id" class="px-3 py-1.5 text-sm rounded text-red-500 hover:bg-red-500/10 font-medium">Delete</button>
                        </template>
                    </div>
                </div>

                <!-- Inline rename / retype -->
                <form v-if="editingId === doc.id" @submit.prevent="saveEdit(doc)" class="mt-3 grid grid-cols-1 sm:grid-cols-[12rem_1fr_auto_auto] gap-2">
                    <select v-model="editForm.type" class="px-3 py-2 rounded-lg border border-border bg-background text-sm" aria-label="Document type">
                        <option v-for="type in requirements.types" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                    <input v-model="editForm.label" type="text" maxlength="100" placeholder="Custom name (optional)"
                           class="px-3 py-2 rounded-lg border border-border bg-background text-sm" aria-label="Document name"/>
                    <button type="submit" :disabled="busyId === doc.id" class="px-4 py-2 text-sm rounded-lg bg-primary text-primary-foreground font-medium hover:bg-primary/90">Save</button>
                    <button type="button" @click="editingId = null" class="px-4 py-2 text-sm rounded-lg border border-border hover:bg-muted">Cancel</button>
                </form>
            </li>
        </ul>

        <input ref="pickerInput" type="file" multiple :accept="ACCEPT_ATTRIBUTE" class="hidden" @change="onPicked"/>
        <input ref="replaceInput" type="file" :accept="ACCEPT_ATTRIBUTE" class="hidden" @change="onReplacePicked"/>

        <DocumentPreview v-if="previewIndex !== null" :documents="documents" :start-index="previewIndex"
                         @close="previewIndex = null" @download="download"/>
    </section>
</template>

<script setup>
import {computed, onMounted, ref} from 'vue'
import {documentsAPI, getApiErrorMessages} from '../../services/api'
import {useDocumentRequirements} from '../../composables/useDocumentRequirements'
import {
    ACCEPT_ATTRIBUTE, fileNameFromResponse, formatBytes, guessDocumentType, saveBlob, validateDocumentFile,
} from '../../utils/documents'
import DocumentPreview from './DocumentPreview.vue'
import {blobErrorMessage} from './blobErrorMessage'

const props = defineProps({
    applicationId: {type: [Number, String], required: true},
    canManage: {type: Boolean, default: false},
})

const actionClass = 'px-3 py-1.5 text-sm bg-primary/20 text-primary rounded hover:bg-primary/30 transition-colors font-medium disabled:opacity-40 disabled:cursor-not-allowed'

const documents = ref([])
const {state: requirements, load: loadRequirements, typeLabel} = useDocumentRequirements()
const required = ref([])
const studyLevelLabel = ref(null)
const zipName = ref('documents.zip')
const loading = ref(true)
const loadError = ref(null)
const notice = ref(null)

const staged = ref([])
const uploading = ref(false)
const dragOver = ref(false)
const pickerInput = ref(null)
const replaceInput = ref(null)
let pickerType = null
let stagedKey = 0

const editingId = ref(null)
const editForm = ref({type: 'other', label: ''})
const replacingId = ref(null)
const busyId = ref(null)
const confirmDeleteId = ref(null)
const previewIndex = ref(null)
const downloadingAll = ref(false)

const checklist = computed(() => required.value
    .map(value => ({value, label: typeLabel(value), count: documents.value.filter(doc => doc.type === value).length})))
const downloadableCount = computed(() => documents.value.filter(doc => doc.file_exists).length)

const show = (type, text) => {
    notice.value = {type, text}
}

const applyResponse = (response) => {
    documents.value = response.data.data.documents
    zipName.value = response.data.data.zip_name
    required.value = response.data.data.requirements?.required || []
    studyLevelLabel.value = response.data.data.study_level_label
}

const load = async () => {
    loading.value = true
    loadError.value = null
    try {
        const [list] = await Promise.all([documentsAPI.list(props.applicationId), loadRequirements()])
        applyResponse(list)
    } catch (err) {
        loadError.value = getApiErrorMessages(err, {fallback: 'Could not load the documents'}).join(' ')
    } finally {
        loading.value = false
    }
}

// Adding files
const openPicker = (type = null) => {
    pickerType = type
    pickerInput.value.click()
}

const stageFiles = (fileList, type = null) => {
    const problems = []
    Array.from(fileList).forEach(file => {
        const problem = validateDocumentFile(file)
        if (problem) {
            problems.push(problem)
            return
        }
        staged.value.push({key: ++stagedKey, file, type: type || guessDocumentType(file.name), label: ''})
    })
    notice.value = problems.length ? {type: 'error', text: problems.join(' ')} : null
}

const onPicked = (event) => {
    stageFiles(event.target.files, pickerType)
    event.target.value = ''
}

const onDrop = (event) => {
    dragOver.value = false
    stageFiles(event.dataTransfer.files)
}

const upload = async () => {
    uploading.value = true
    try {
        applyResponse(await documentsAPI.upload(props.applicationId, staged.value))
        show('success', `${staged.value.length} document${staged.value.length === 1 ? '' : 's'} uploaded.`)
        staged.value = []
    } catch (err) {
        show('error', getApiErrorMessages(err, {fallback: 'Upload failed', fileNames: staged.value.map(item => item.file.name)}).join(' '))
    } finally {
        uploading.value = false
    }
}

// Rename / change type
const startEdit = (doc) => {
    confirmDeleteId.value = null
    editingId.value = doc.id
    editForm.value = {type: doc.type, label: doc.label || ''}
}

const saveEdit = async (doc) => {
    busyId.value = doc.id
    try {
        applyResponse(await documentsAPI.update(doc.id, {type: editForm.value.type, label: editForm.value.label || null}))
        editingId.value = null
        show('success', 'Document updated.')
    } catch (err) {
        show('error', getApiErrorMessages(err, {fallback: 'Could not update the document'}).join(' '))
    } finally {
        busyId.value = null
    }
}

// Replace the file, keeping type and name
const startReplace = (doc) => {
    replacingId.value = doc.id
    replaceInput.value.click()
}

const onReplacePicked = async (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    const doc = documents.value.find(d => d.id === replacingId.value)
    if (!file || !doc) return

    const problem = validateDocumentFile(file)
    if (problem) {
        show('error', problem)
        return
    }

    busyId.value = doc.id
    try {
        applyResponse(await documentsAPI.replace(doc.id, file))
        show('success', `${doc.display_name} replaced.`)
    } catch (err) {
        show('error', getApiErrorMessages(err, {fallback: 'Could not replace the document', fileNames: [file.name]}).join(' '))
    } finally {
        busyId.value = null
        replacingId.value = null
    }
}

const remove = async (doc) => {
    busyId.value = doc.id
    try {
        applyResponse(await documentsAPI.remove(doc.id))
        show('success', `${doc.display_name} deleted.`)
    } catch (err) {
        show('error', getApiErrorMessages(err, {fallback: 'Could not delete the document'}).join(' '))
    } finally {
        busyId.value = null
        confirmDeleteId.value = null
    }
}

// Viewing and downloading
const preview = (index) => {
    if (documents.value[index]?.file_exists) previewIndex.value = index
}

const download = async (doc) => {
    busyId.value = doc.id
    try {
        const response = await documentsAPI.file(doc.id, {download: true})
        saveBlob(response.data, doc.file_name)
    } catch (err) {
        show('error', await blobErrorMessage(err, 'Download failed'))
    } finally {
        busyId.value = null
    }
}

const downloadAll = async () => {
    downloadingAll.value = true
    try {
        const response = await documentsAPI.downloadAll(props.applicationId)
        saveBlob(response.data, fileNameFromResponse(response, zipName.value))
    } catch (err) {
        show('error', await blobErrorMessage(err, 'Could not download the documents'))
    } finally {
        downloadingAll.value = false
    }
}

const formatDate = (iso) => new Date(iso).toLocaleDateString(undefined, {day: 'numeric', month: 'short', year: 'numeric'})

const extensionClass = (extension) => ({
    pdf: 'bg-red-500/15 text-red-600',
    doc: 'bg-blue-500/15 text-blue-600',
    docx: 'bg-blue-500/15 text-blue-600',
    jpg: 'bg-emerald-500/15 text-emerald-600',
    jpeg: 'bg-emerald-500/15 text-emerald-600',
    png: 'bg-emerald-500/15 text-emerald-600',
}[extension] || 'bg-muted text-muted-foreground')

onMounted(load)
</script>
