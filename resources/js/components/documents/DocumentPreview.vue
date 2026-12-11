<template>
    <!-- Rendered under <body>: a parent with backdrop-filter or transform (e.g. .glass-card)
         would otherwise make "fixed inset-0" cover that parent instead of the window. -->
    <Teleport to="body">
    <div class="fixed inset-0 z-[60] flex items-center justify-center bg-black/60 backdrop-blur-sm p-2 sm:p-4"
         role="dialog" aria-modal="true" :aria-label="`Preview of ${current?.file_name}`"
         @click.self="$emit('close')">
        <div class="bg-card border border-border rounded-xl shadow-2xl w-full max-w-5xl h-[92vh] flex flex-col overflow-hidden">
            <!-- Header -->
            <div class="flex items-center gap-3 px-4 py-3 border-b border-border bg-muted/30">
                <div class="min-w-0 flex-1">
                    <p class="font-semibold truncate">{{ current?.display_name }}</p>
                    <p class="text-xs text-muted-foreground truncate">
                        {{ current?.file_name }} · {{ formatBytes(current?.size) }}
                        <span v-if="documents.length > 1"> · {{ index + 1 }} of {{ documents.length }}</span>
                    </p>
                </div>
                <div v-if="documents.length > 1" class="flex items-center gap-1">
                    <button type="button" @click="go(-1)" class="p-2 rounded-lg hover:bg-muted" title="Previous (←)" aria-label="Previous document">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                    <button type="button" @click="go(1)" class="p-2 rounded-lg hover:bg-muted" title="Next (→)" aria-label="Next document">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
                <button type="button" @click="$emit('download', current)" :disabled="!current?.file_exists"
                        class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium hover:bg-primary/90 disabled:opacity-50">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Download
                </button>
                <button ref="closeButton" type="button" @click="$emit('close')" class="p-2 rounded-lg hover:bg-muted" title="Close (Esc)" aria-label="Close preview">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 min-h-0 bg-muted/40 flex items-center justify-center">
                <div v-if="loading" class="flex flex-col items-center gap-3 text-muted-foreground">
                    <div class="w-8 h-8 border-2 border-primary border-t-transparent rounded-full animate-spin"></div>
                    <p class="text-sm">Loading preview…</p>
                </div>

                <div v-else-if="message" class="max-w-sm text-center p-6 space-y-3">
                    <svg class="w-12 h-12 mx-auto text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <p class="text-sm" :class="isError ? 'text-red-500' : 'text-muted-foreground'">{{ message }}</p>
                    <button v-if="current?.file_exists" type="button" @click="$emit('download', current)"
                            class="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium hover:bg-primary/90">
                        Download {{ current?.extension?.toUpperCase() }}
                    </button>
                </div>

                <img v-else-if="isImage" :src="objectUrl" :alt="current?.display_name" class="max-w-full max-h-full object-contain"/>
                <iframe v-else :src="objectUrl" :title="current?.file_name" class="w-full h-full bg-white"></iframe>
            </div>
        </div>
    </div>
    </Teleport>
</template>

<script setup>
import {computed, onBeforeUnmount, onMounted, ref, watch} from 'vue'
import {documentsAPI} from '../../services/api'
import {formatBytes} from '../../utils/documents'
import {blobErrorMessage} from './blobErrorMessage'

const props = defineProps({
    documents: {type: Array, required: true},
    startIndex: {type: Number, default: 0},
})
const emit = defineEmits(['close', 'download'])
const closeButton = ref(null)

const index = ref(props.startIndex)
const loading = ref(false)
const objectUrl = ref(null)
const message = ref(null)
const isError = ref(false)

const current = computed(() => props.documents[index.value])
const isImage = computed(() => current.value?.mime_type?.startsWith('image/'))

let requestId = 0

const releaseUrl = () => {
    if (objectUrl.value) URL.revokeObjectURL(objectUrl.value)
    objectUrl.value = null
}

const load = async () => {
    const doc = current.value
    const thisRequest = ++requestId
    releaseUrl()
    message.value = null
    isError.value = false

    if (!doc) return
    if (!doc.file_exists) {
        message.value = 'This file is missing on the server, so it cannot be shown.'
        isError.value = true
        return
    }
    if (!doc.previewable) {
        message.value = `${doc.extension?.toUpperCase() || 'This'} files cannot be previewed in the browser. Download it to open it.`
        return
    }

    loading.value = true
    try {
        const response = await documentsAPI.file(doc.id)
        if (thisRequest !== requestId) return // the user already moved on to another doc
        objectUrl.value = URL.createObjectURL(response.data)
    } catch (err) {
        if (thisRequest !== requestId) return
        message.value = await blobErrorMessage(err, 'The preview could not be loaded.')
        isError.value = true
    } finally {
        if (thisRequest === requestId) loading.value = false
    }
}

const go = (step) => {
    const count = props.documents.length
    index.value = (index.value + step + count) % count
}

const onKey = (event) => {
    if (event.key === 'Escape') emit('close')
    if (event.key === 'ArrowLeft' && props.documents.length > 1) go(-1)
    if (event.key === 'ArrowRight' && props.documents.length > 1) go(1)
}

watch(current, load)
// Keep the page behind the preview from scrolling, and give keyboard users a starting point
let previousOverflow = ''
let previousFocus = null

onMounted(() => {
    load()
    window.addEventListener('keydown', onKey)
    previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    previousFocus = document.activeElement
    closeButton.value?.focus()
})
onBeforeUnmount(() => {
    requestId++
    releaseUrl()
    window.removeEventListener('keydown', onKey)
    document.body.style.overflow = previousOverflow
    previousFocus?.focus?.()
})
</script>
