<template>
    <section class="glass-card rounded-xl p-4 sm:p-6" aria-labelledby="documents-step-heading">
        <div class="mb-6">
            <h2 id="documents-step-heading" class="text-lg font-bold">Study Level &amp; Documents</h2>
            <p class="text-sm text-muted-foreground mt-1 max-w-[65ch]">
                The study level decides which documents are compulsory. Files are renamed after the student, e.g.
                <span class="font-mono text-foreground" translate="no">Okafor_Chidi_CV.pdf</span>.
            </p>
        </div>

        <!-- Requirements failed to load -->
        <div v-if="requirements.error" role="alert"
             class="p-4 rounded-lg bg-red-500/10 border border-red-500/20 text-red-500 text-sm flex flex-wrap items-center justify-between gap-3">
            <span>{{ requirements.error }}</span>
            <button type="button" @click="load(true)" class="px-3 py-1.5 rounded-lg border border-red-500/30 font-medium hover:bg-red-500/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                Retry
            </button>
        </div>

        <div v-else class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_19rem] gap-x-8 gap-y-6">
            <!-- Study level -->
            <div class="space-y-2 lg:col-start-1">
                <label for="study_level" class="text-sm font-medium">Study Level <span class="text-red-500" aria-hidden="true">*</span></label>
                <select id="study_level" name="study_level" ref="levelSelect"
                        :value="studyLevel" @change="$emit('update:studyLevel', $event.target.value)"
                        :disabled="!requirements.loaded" required
                        :aria-invalid="levelError ? 'true' : 'false'"
                        :aria-describedby="levelError ? 'study_level_error' : 'study_level_help'"
                        class="w-full px-4 py-3 bg-input text-foreground border rounded-lg transition-[border-color,box-shadow] duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                        :class="levelError ? 'border-red-500' : 'border-border'">
                    <option value="" disabled>{{ requirements.loaded ? 'Choose a study level…' : 'Loading levels…' }}</option>
                    <option v-for="level in requirements.levels" :key="level.value" :value="level.value">{{ level.label }}</option>
                </select>
                <p v-if="levelError" id="study_level_error" class="text-sm text-red-500">{{ levelError }}</p>
                <p v-else id="study_level_help" class="text-sm text-muted-foreground">
                    {{ selectedLevel ? selectedLevel.examples : 'Pick the qualification the student is applying for.' }}
                </p>
            </div>

            <!-- Checklist (beside the slots on large screens, under the select on small ones) -->
            <aside class="lg:col-start-2 lg:row-start-1 lg:row-span-2" aria-labelledby="checklist-heading">
                <div class="lg:sticky lg:top-24 rounded-xl border border-border bg-card p-4 sm:p-5">
                    <div class="flex items-baseline justify-between gap-3">
                        <h3 id="checklist-heading" class="text-sm font-semibold">Checklist</h3>
                        <span v-if="selectedLevel" class="text-xs font-medium text-primary">{{ selectedLevel.label }}</span>
                    </div>

                    <template v-if="selectedLevel">
                        <p class="mt-3 text-sm" aria-live="polite">
                            <span class="font-semibold tabular-nums">{{ requiredDone }}</span>
                            <span class="text-muted-foreground"> of </span>
                            <span class="font-semibold tabular-nums">{{ selectedLevel.required.length }}</span>
                            <span class="text-muted-foreground"> compulsory documents attached</span>
                        </p>
                        <div class="mt-2 h-1.5 rounded-full bg-muted overflow-hidden" aria-hidden="true">
                            <div class="h-full w-full origin-left rounded-full transition-transform duration-300 ease-out"
                                 :class="allRequiredDone ? 'bg-green-500' : 'bg-primary'"
                                 :style="{transform: `scaleX(${progress})`}"></div>
                        </div>

                        <TransitionGroup tag="ul" name="checklist" class="mt-4 space-y-2.5 relative hidden lg:block">
                            <li v-for="value in selectedLevel.required" :key="value" class="flex items-start gap-2.5 text-sm">
                                <span class="mt-0.5 size-4 shrink-0 rounded-full flex items-center justify-center transition-colors duration-200"
                                      :class="filesFor(value).length ? 'bg-green-500 text-white' : (attempted ? 'border-2 border-red-500' : 'border-2 border-border')"
                                      aria-hidden="true">
                                    <svg v-if="filesFor(value).length" class="size-2.5" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M2.5 6.5l2.5 2.5 4.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span :class="filesFor(value).length ? 'text-muted-foreground' : ''">
                                    {{ typeLabel(value) }}
                                    <span class="sr-only">{{ filesFor(value).length ? '(attached)' : '(missing)' }}</span>
                                </span>
                            </li>
                        </TransitionGroup>

                        <p v-if="selectedLevel.optional.length" class="mt-4 pt-3 border-t border-border text-xs text-muted-foreground">
                            Optional: <span class="tabular-nums">{{ optionalDone }}</span> of <span class="tabular-nums">{{ selectedLevel.optional.length }}</span> added
                        </p>
                    </template>

                    <p v-else class="mt-3 text-sm text-muted-foreground">
                        Choose a study level to see which documents this application needs.
                    </p>
                </div>
            </aside>

            <!-- Upload slots -->
            <div class="lg:col-start-1 space-y-8 min-w-0">
                <div v-if="!requirements.loaded" class="space-y-3" aria-hidden="true">
                    <div v-for="n in 3" :key="n" class="h-[4.5rem] rounded-xl bg-muted/60 animate-pulse"></div>
                </div>

                <div v-else-if="!selectedLevel"
                     class="rounded-xl border border-dashed border-border px-6 py-10 text-center">
                    <svg class="size-8 mx-auto text-muted-foreground" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <p class="mt-3 text-sm font-medium">No study level yet</p>
                    <p class="mt-1 text-sm text-muted-foreground">The documents to upload appear here once you pick one.</p>
                </div>

                <template v-else>
                    <div v-if="attempted && missingRequired.length" role="alert"
                         class="p-4 rounded-lg bg-red-500/10 border border-red-500/20 text-sm text-red-600 dark:text-red-400">
                        Attach the compulsory documents still missing: {{ missingRequired.map(typeLabel).join(', ') }}.
                    </div>

                    <div v-for="group in slotGroups" :key="group.key" class="space-y-3">
                        <h3 class="text-sm font-semibold flex items-center gap-2">
                            {{ group.title }}
                            <span class="text-xs font-normal text-muted-foreground tabular-nums">{{ group.types.length }}</span>
                        </h3>
                        <ul class="space-y-3">
                            <li v-for="value in group.types" :key="value"
                                class="rounded-xl border p-4 transition-[border-color,background-color] duration-200"
                                :class="slotClass(value, group.key)"
                                @dragover.prevent="dragTarget = value" @dragleave.prevent="dragTarget = null" @drop.prevent="onDrop($event, value)">
                                <div class="grid grid-cols-[auto_minmax(0,1fr)] sm:grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3">
                                    <span class="size-9 shrink-0 rounded-lg flex items-center justify-center"
                                          :class="filesFor(value).length ? 'bg-green-500/15 text-green-600 dark:text-green-400' : 'bg-muted text-muted-foreground'"
                                          aria-hidden="true">
                                        <svg v-if="filesFor(value).length" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12.5l4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <svg v-else class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium">{{ typeLabel(value) }}</p>
                                        <p class="text-xs text-muted-foreground mt-0.5">{{ typeOf(value)?.hint }}</p>
                                    </div>
                                    <button v-if="!filesFor(value).length" type="button" :ref="el => setSlotButton(value, el)"
                                            @click="pick(value)" :aria-label="`Upload ${typeLabel(value)}`"
                                            class="col-span-2 sm:col-span-1 inline-flex items-center justify-center gap-2 min-h-11 px-4 rounded-lg border border-border bg-background text-sm font-medium hover:bg-muted hover:border-primary/40 active:scale-[0.98] transition-[background-color,border-color,transform] duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                                        Upload
                                    </button>
                                </div>

                                <!-- Attached files -->
                                <ul v-if="filesFor(value).length" class="mt-3 space-y-2 sm:pl-12">
                                    <li v-for="item in filesFor(value)" :key="item.key"
                                        class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-muted/50 px-3 py-2">
                                        <span class="min-w-0 flex-1 text-sm break-all">{{ item.file.name }}
                                            <span class="text-xs text-muted-foreground tabular-nums whitespace-nowrap"> · {{ formatBytes(item.file.size) }}</span>
                                        </span>
                                        <span class="flex items-center gap-1">
                                            <button type="button" @click="pick(value, item.key)" :aria-label="`Replace ${item.file.name}`" :class="fileActionClass">Replace</button>
                                            <button type="button" @click="remove(item.key)" :aria-label="`Remove ${item.file.name}`" :class="[fileActionClass, 'text-red-600 dark:text-red-400 hover:bg-red-500/10']">Remove</button>
                                        </span>
                                    </li>
                                    <li>
                                        <button type="button" @click="pick(value)" :class="[fileActionClass, 'text-primary']">+ Add Another File</button>
                                    </li>
                                </ul>

                                <p v-if="slotErrors[value]" class="mt-2 text-sm text-red-500 sm:pl-12" role="alert">{{ slotErrors[value] }}</p>
                            </li>
                        </ul>
                    </div>

                    <!-- Anything else -->
                    <div class="space-y-3">
                        <h3 class="text-sm font-semibold">Additional Documents</h3>
                        <button type="button" @click="pick(null)"
                                @dragover.prevent="dragTarget = 'extra'" @dragleave.prevent="dragTarget = null" @drop.prevent="onDrop($event, null)"
                                class="w-full rounded-xl border-2 border-dashed px-4 py-5 text-sm text-muted-foreground transition-[border-color,background-color] duration-200 hover:border-primary hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                :class="dragTarget === 'extra' ? 'border-primary bg-primary/5 text-foreground' : 'border-border'">
                            <span class="font-medium text-foreground">Drop files or click to add</span>
                            <span class="block text-xs mt-1">PDF, Word, JPG or PNG, up to 10&nbsp;MB each. Files are sorted into the slots above when the name says what they are.</span>
                        </button>
                        <p v-if="slotErrors.extra" class="text-sm text-red-500" role="alert">{{ slotErrors.extra }}</p>

                        <ul v-if="extras.length" class="space-y-2">
                            <li v-for="item in extras" :key="item.key"
                                class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_12rem_12rem_auto] items-center gap-2 rounded-lg border border-border p-3">
                                <span class="text-sm break-all min-w-0">{{ item.file.name }}
                                    <span class="text-xs text-muted-foreground tabular-nums whitespace-nowrap"> · {{ formatBytes(item.file.size) }}</span>
                                </span>
                                <select :value="item.type" @change="update(item.key, {type: $event.target.value})"
                                        :aria-label="`Document type for ${item.file.name}`" :name="`extra_type_${item.key}`"
                                        class="px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-foreground text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                                    <option v-for="type in requirements.types" :key="type.value" :value="type.value">{{ type.label }}</option>
                                </select>
                                <input :value="item.label" @input="update(item.key, {label: $event.target.value})" type="text" maxlength="100"
                                       :name="`extra_label_${item.key}`" autocomplete="off" :aria-label="`Name for ${item.file.name}`"
                                       :placeholder="item.type === 'other' ? 'Name, e.g. Bank Statement…' : 'Custom name (optional)…'"
                                       class="px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                                <button type="button" @click="remove(item.key)" :aria-label="`Remove ${item.file.name}`" :class="[fileActionClass, 'text-red-600 dark:text-red-400 hover:bg-red-500/10 justify-self-start']">Remove</button>
                            </li>
                        </ul>
                    </div>
                </template>
            </div>
        </div>

        <input ref="fileInput" type="file" :multiple="!replacingKey" :accept="ACCEPT_ATTRIBUTE" class="hidden" tabindex="-1" @change="onPicked"/>
    </section>
</template>

<script setup>
import {computed, nextTick, onMounted, reactive, ref, watch} from 'vue'
import {useDocumentRequirements} from '../../composables/useDocumentRequirements'
import {ACCEPT_ATTRIBUTE, formatBytes, guessDocumentType, validateDocumentFile} from '../../utils/documents'

const props = defineProps({
    studyLevel: {type: String, default: ''},
    // [{key, file, type, label}]
    documents: {type: Array, required: true},
})
const emit = defineEmits(['update:studyLevel', 'update:documents'])

const {state: requirements, load, typeOf, typeLabel, levelOf} = useDocumentRequirements()

const fileActionClass = 'min-h-11 sm:min-h-9 px-2.5 rounded-md text-sm font-medium hover:bg-muted transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary'

const fileInput = ref(null)
const levelSelect = ref(null)
const slotButtons = {}
const slotErrors = reactive({})
const dragTarget = ref(null)
const attempted = ref(false)
const levelError = ref(null)
let pickingType = null
const replacingKey = ref(null)
let nextKey = Date.now()

const selectedLevel = computed(() => levelOf(props.studyLevel))
const filesFor = (type) => props.documents.filter(item => item.type === type)

const slotGroups = computed(() => selectedLevel.value ? [
    {key: 'required', title: 'Compulsory', types: selectedLevel.value.required},
    {key: 'optional', title: 'Optional', types: selectedLevel.value.optional},
].filter(group => group.types.length) : [])

// Files whose type has no slot at this level (including "Other") are listed under Additional Documents
const extras = computed(() => {
    const slotted = new Set([...(selectedLevel.value?.required || []), ...(selectedLevel.value?.optional || [])])
    return props.documents.filter(item => !slotted.has(item.type))
})

const missingRequired = computed(() => (selectedLevel.value?.required || []).filter(type => !filesFor(type).length))
const requiredDone = computed(() => (selectedLevel.value?.required.length || 0) - missingRequired.value.length)
const optionalDone = computed(() => (selectedLevel.value?.optional || []).filter(type => filesFor(type).length).length)
const allRequiredDone = computed(() => selectedLevel.value && !missingRequired.value.length)
const progress = computed(() => selectedLevel.value?.required.length ? requiredDone.value / selectedLevel.value.required.length : 0)

const slotClass = (type, groupKey) => {
    if (dragTarget.value === type) return 'border-primary bg-primary/5'
    if (filesFor(type).length) return 'border-green-500/30 bg-green-500/[0.03]'
    if (attempted.value && groupKey === 'required') return 'border-red-500/50 bg-red-500/[0.03]'
    return 'border-border bg-background/40'
}

const setSlotButton = (type, el) => {
    if (el) slotButtons[type] = el
    else delete slotButtons[type]
}

// Adding, replacing and removing files
const pick = (type, replaceKey = null) => {
    pickingType = type
    replacingKey.value = replaceKey
    nextTick(() => fileInput.value.click())
}

const addFiles = (fileList, type) => {
    const errorKey = type || 'extra'
    const problems = []
    const added = []
    for (const file of Array.from(fileList)) {
        const problem = validateDocumentFile(file)
        if (problem) problems.push(problem)
        else added.push({key: ++nextKey, file, type: type || guessDocumentType(file.name), label: ''})
    }
    slotErrors[errorKey] = problems.join(' ') || null
    if (added.length) emit('update:documents', [...props.documents, ...added])
}

const onPicked = (event) => {
    // Copy first: the FileList is live and clearing the input (so the same file can be picked again) empties it
    const files = Array.from(event.target.files || [])
    event.target.value = ''
    if (!files.length) return

    if (replacingKey.value) {
        const problem = validateDocumentFile(files[0])
        slotErrors[pickingType] = problem
        if (!problem) update(replacingKey.value, {file: files[0]})
        replacingKey.value = null
        return
    }
    addFiles(files, pickingType)
}

const onDrop = (event, type) => {
    dragTarget.value = null
    addFiles(event.dataTransfer.files, type)
}

const update = (key, changes) => {
    emit('update:documents', props.documents.map(item => item.key === key ? {...item, ...changes} : item))
}

const remove = (key) => {
    emit('update:documents', props.documents.filter(item => item.key !== key))
}

/** Called before review: flags what is missing and moves focus to it. Returns true when complete. */
const validate = async () => {
    attempted.value = true
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches

    if (!selectedLevel.value) {
        levelError.value = 'Choose the study level the student is applying for.'
        levelSelect.value?.scrollIntoView({block: 'center', behavior: reduceMotion ? 'auto' : 'smooth'})
        levelSelect.value?.focus({preventScroll: true})
        return false
    }

    if (missingRequired.value.length) {
        await nextTick()
        const button = slotButtons[missingRequired.value[0]]
        button?.scrollIntoView({block: 'center', behavior: reduceMotion ? 'auto' : 'smooth'})
        button?.focus({preventScroll: true})
        return false
    }
    return true
}

watch(() => props.studyLevel, (value) => {
    if (value) levelError.value = null
})

onMounted(() => load())
defineExpose({validate})
</script>

<style scoped>
/* Checklist items fade and slide when the study level changes; nothing moves for reduced-motion users */
@media (prefers-reduced-motion: no-preference) {
    .checklist-enter-active,
    .checklist-leave-active,
    .checklist-move {
        transition: opacity 200ms ease-out, transform 200ms ease-out;
    }

    .checklist-enter-from,
    .checklist-leave-to {
        opacity: 0;
        transform: translateX(-6px);
    }

    .checklist-leave-active {
        position: absolute;
    }
}
</style>
