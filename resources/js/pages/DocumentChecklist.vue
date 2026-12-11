<template>
    <div class="min-h-screen bg-background animate-fade-in">
        <main class="container mx-auto px-4 sm:px-6 py-6 sm:py-8 pb-32">
            <header class="mb-8 max-w-3xl">
                <h1 class="text-2xl sm:text-3xl font-bold mb-2 text-balance">Document Checklist</h1>
                <p class="text-muted-foreground text-pretty">
                    Choose which documents each study level needs. Changes apply straight away: new applications must include the
                    compulsory documents, and existing applications show any that are missing.
                </p>
            </header>

            <!-- Loading -->
            <div v-if="loading" class="grid grid-cols-1 lg:grid-cols-[16rem_minmax(0,1fr)] gap-6" aria-hidden="true">
                <div class="h-72 rounded-xl bg-muted/60 animate-pulse"></div>
                <div class="h-[28rem] rounded-xl bg-muted/60 animate-pulse"></div>
            </div>

            <div v-else-if="loadError" role="alert" class="p-4 rounded-lg bg-red-500/10 border border-red-500/20 text-red-500 text-sm flex flex-wrap items-center justify-between gap-3">
                {{ loadError }}
                <button type="button" @click="load" class="px-3 py-1.5 rounded-lg border border-red-500/30 font-medium hover:bg-red-500/10">Retry</button>
            </div>

            <template v-else>
                <div aria-live="polite" class="sr-only">{{ liveMessage }}</div>

                <section class="grid grid-cols-1 lg:grid-cols-[16rem_minmax(0,1fr)] gap-6 items-start" aria-labelledby="levels-heading">
                    <!-- Study levels -->
                    <div class="glass-card rounded-xl p-3">
                        <h2 id="levels-heading" class="px-2 pt-1 pb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Study Levels</h2>
                        <ul class="space-y-1">
                            <li v-for="level in levels" :key="level.id">
                                <button type="button" @click="selectedId = level.id" :aria-current="level.id === selectedId ? 'true' : undefined"
                                        class="w-full min-h-11 px-3 py-2 rounded-lg text-left text-sm flex items-center gap-2 transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                        :class="level.id === selectedId ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'">
                                    <span class="flex-1 min-w-0 truncate" :class="{'line-through opacity-70': !draftOf(level).is_active}">{{ draftOf(level).label || 'Untitled level' }}</span>
                                    <span v-if="isDirty(level)" class="size-2 rounded-full shrink-0" :class="level.id === selectedId ? 'bg-primary-foreground' : 'bg-amber-500'" title="Unsaved changes"></span>
                                    <span class="sr-only">{{ isDirty(level) ? '(unsaved changes)' : '' }}{{ !draftOf(level).is_active ? ' (retired)' : '' }}</span>
                                    <span class="text-xs tabular-nums shrink-0" :class="level.id === selectedId ? 'text-primary-foreground/80' : 'text-muted-foreground'">{{ countOf(level, 'required') }}</span>
                                </button>
                            </li>
                        </ul>

                        <form v-if="addingLevel" @submit.prevent="addLevel" class="mt-3 p-2 space-y-2 border-t border-border">
                            <label for="new_level_label" class="text-xs font-medium">New Study Level</label>
                            <input id="new_level_label" v-model="newLevel.label" name="new_level_label" required maxlength="100" autocomplete="off"
                                   placeholder="e.g. Top-up Degree…" class="w-full px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                            <input v-model="newLevel.examples" name="new_level_examples" maxlength="255" autocomplete="off" aria-label="Examples"
                                   placeholder="Examples, e.g. BSc Top-up…" class="w-full px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                            <p v-if="newLevelError" class="text-xs text-red-500" role="alert">{{ newLevelError }}</p>
                            <div class="flex gap-2">
                                <button type="submit" :disabled="busy" class="flex-1 min-h-10 rounded-lg bg-primary text-primary-foreground text-sm font-medium hover:bg-primary/90 disabled:opacity-50">Add Level</button>
                                <button type="button" @click="addingLevel = false" class="min-h-10 px-3 rounded-lg border border-border text-sm hover:bg-muted">Cancel</button>
                            </div>
                        </form>
                        <button v-else type="button" @click="addingLevel = true"
                                class="mt-2 w-full min-h-11 px-3 rounded-lg text-sm font-medium text-primary hover:bg-primary/10 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                            + Add Study Level
                        </button>
                    </div>

                    <!-- Selected level -->
                    <div v-if="selected" class="glass-card rounded-xl p-4 sm:p-6 min-w-0">
                        <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-4 items-end">
                            <div class="space-y-2">
                                <label for="level_label" class="text-sm font-medium">Name</label>
                                <input id="level_label" v-model="selectedDraft.label" name="level_label" required maxlength="100" autocomplete="off"
                                       class="w-full px-4 py-3 bg-input border border-border rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                            </div>
                            <div class="space-y-2">
                                <label for="level_examples" class="text-sm font-medium">Examples</label>
                                <input id="level_examples" v-model="selectedDraft.examples" name="level_examples" maxlength="255" autocomplete="off"
                                       placeholder="e.g. MSc, MA, MBA…" class="w-full px-4 py-3 bg-input border border-border rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                            </div>
                            <div class="flex items-center gap-3 md:pb-3">
                                <button type="button" role="switch" :aria-checked="selectedDraft.is_active ? 'true' : 'false'" aria-labelledby="level_available_label"
                                        @click="selectedDraft.is_active = !selectedDraft.is_active"
                                        class="relative h-6 w-11 shrink-0 rounded-full transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                                        :class="selectedDraft.is_active ? 'bg-green-500' : 'bg-muted-foreground/40'">
                                    <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform duration-200"
                                          :class="selectedDraft.is_active ? 'translate-x-5' : 'translate-x-0'"></span>
                                </button>
                                <span id="level_available_label" class="text-sm">{{ selectedDraft.is_active ? 'Available' : 'Retired' }}</span>
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-muted-foreground">Retired levels can't be picked for new applications. Applications that already use them keep their checklist.</p>

                        <div class="mt-8 flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="text-lg font-bold">Documents</h2>
                            <p class="text-sm text-muted-foreground">
                                <span class="font-semibold text-foreground tabular-nums">{{ countOf(selected, 'required') }}</span> compulsory ·
                                <span class="font-semibold text-foreground tabular-nums">{{ countOf(selected, 'optional') }}</span> optional
                            </p>
                        </div>

                        <ul class="mt-4 divide-y divide-border border-y border-border">
                            <li v-for="type in typesForLevel" :key="type.key" class="py-3 grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_auto] items-center gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium" :id="`req_${type.key}`">
                                        {{ type.label }}
                                        <span v-if="!type.is_active" class="ml-1 text-[11px] font-medium px-1.5 py-0.5 rounded bg-muted text-muted-foreground">Retired type</span>
                                    </p>
                                    <p v-if="type.hint" class="text-xs text-muted-foreground mt-0.5">{{ type.hint }}</p>
                                </div>
                                <div role="radiogroup" :aria-labelledby="`req_${type.key}`" class="inline-flex rounded-lg border border-border p-0.5 bg-muted/40">
                                    <label v-for="option in requirementOptions" :key="option.value"
                                           class="relative cursor-pointer select-none min-h-10 px-3 inline-flex items-center rounded-md text-xs sm:text-sm font-medium transition-colors duration-150 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary"
                                           :class="requirementOf(type.key) === option.value ? option.activeClass : 'text-muted-foreground hover:text-foreground'">
                                        <input type="radio" class="sr-only" :name="`req_${selected.id}_${type.key}`" :value="option.value"
                                               :checked="requirementOf(type.key) === option.value" @change="setRequirement(type.key, option.value)"/>
                                        {{ option.label }}
                                    </label>
                                </div>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Document types -->
                <section class="mt-10 glass-card rounded-xl p-4 sm:p-6" aria-labelledby="types-heading">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-1">
                        <h2 id="types-heading" class="text-lg font-bold">Document Types</h2>
                        <p class="text-sm text-muted-foreground tabular-nums">{{ types.filter(t => t.is_active).length }} available</p>
                    </div>
                    <p class="text-sm text-muted-foreground mb-4 max-w-[65ch]">The kinds of document agents can upload. A type's name is used in file names, e.g. <span class="font-mono" translate="no">Okafor_Chidi_CV.pdf</span>. Retiring a type hides it from new uploads; files already uploaded keep it.</p>

                    <ul class="divide-y divide-border border-y border-border">
                        <li v-for="type in types" :key="type.id" class="py-3">
                            <form v-if="editingTypeId === type.id" @submit.prevent="saveType(type)" class="grid grid-cols-1 md:grid-cols-[14rem_minmax(0,1fr)_auto] gap-2 items-start">
                                <input v-model="typeDraft.label" :name="`type_label_${type.id}`" required maxlength="100" autocomplete="off" aria-label="Name"
                                       class="px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                                <input v-model="typeDraft.hint" :name="`type_hint_${type.id}`" maxlength="255" autocomplete="off" aria-label="What to upload"
                                       placeholder="What to upload, e.g. Last 6 months…" class="px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                                <div class="flex gap-2">
                                    <button type="submit" :disabled="busy" class="min-h-11 px-4 rounded-lg bg-primary text-primary-foreground text-sm font-medium hover:bg-primary/90 disabled:opacity-50">Save</button>
                                    <button type="button" @click="editingTypeId = null" class="min-h-11 px-4 rounded-lg border border-border text-sm hover:bg-muted">Cancel</button>
                                </div>
                                <p v-if="typeError" class="md:col-span-3 text-sm text-red-500" role="alert">{{ typeError }}</p>
                            </form>
                            <div v-else class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_auto] items-center gap-2">
                                <div class="min-w-0" :class="{'opacity-60': !type.is_active}">
                                    <p class="text-sm font-medium">
                                        {{ type.label }}
                                        <span v-if="!type.is_active" class="ml-1 text-[11px] font-medium px-1.5 py-0.5 rounded bg-muted text-muted-foreground">Retired</span>
                                        <span v-if="type.is_system" class="ml-1 text-[11px] font-medium px-1.5 py-0.5 rounded bg-muted text-muted-foreground">Always available</span>
                                    </p>
                                    <p class="text-xs text-muted-foreground mt-0.5">{{ type.hint || 'No description' }}</p>
                                </div>
                                <div class="flex gap-1">
                                    <button type="button" @click="editType(type)" :aria-label="`Edit ${type.label}`" class="min-h-10 px-3 rounded-lg text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">Edit</button>
                                    <button v-if="!type.is_system" type="button" @click="toggleType(type)" :disabled="busy" :aria-label="`${type.is_active ? 'Retire' : 'Restore'} ${type.label}`"
                                            class="min-h-10 px-3 rounded-lg text-sm font-medium hover:bg-muted disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            :class="type.is_active ? 'text-red-600 dark:text-red-400' : 'text-primary'">
                                        {{ type.is_active ? 'Retire' : 'Restore' }}
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <form @submit.prevent="addType" class="mt-4 grid grid-cols-1 md:grid-cols-[14rem_minmax(0,1fr)_auto] gap-2 items-start">
                        <div>
                            <label for="new_type_label" class="sr-only">New document type name</label>
                            <input id="new_type_label" v-model="newType.label" name="new_type_label" required maxlength="100" autocomplete="off"
                                   placeholder="New type, e.g. Bank Statement…" class="w-full px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                        </div>
                        <div>
                            <label for="new_type_hint" class="sr-only">What to upload</label>
                            <input id="new_type_hint" v-model="newType.hint" name="new_type_hint" maxlength="255" autocomplete="off"
                                   placeholder="What to upload, e.g. Last 6 months, stamped by the bank…" class="w-full px-3 py-2 min-h-11 rounded-lg border border-border bg-input text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"/>
                        </div>
                        <button type="submit" :disabled="busy" class="min-h-11 px-4 rounded-lg border border-border text-sm font-medium hover:bg-muted disabled:opacity-50">Add Document Type</button>
                        <p v-if="newTypeError" class="md:col-span-3 text-sm text-red-500" role="alert">{{ newTypeError }}</p>
                    </form>
                </section>
            </template>
        </main>

        <!-- Save bar: appears while any level has unsaved changes -->
        <Transition enter-from-class="translate-y-full opacity-0" leave-to-class="translate-y-full opacity-0"
                    enter-active-class="transition-[transform,opacity] duration-200 ease-out" leave-active-class="transition-[transform,opacity] duration-150 ease-in">
            <div v-if="dirtyLevels.length" class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 backdrop-blur-sm pb-[env(safe-area-inset-bottom)]">
                <div class="container mx-auto px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm">
                        <span class="font-semibold">Unsaved changes</span>
                        <span class="text-muted-foreground"> in {{ dirtyLevels.map(l => draftOf(l).label || 'Untitled level').join(', ') }}</span>
                    </p>
                    <p v-if="saveError" class="text-sm text-red-500 w-full order-last" role="alert">{{ saveError }}</p>
                    <div class="flex gap-2">
                        <button type="button" @click="discard" :disabled="busy" class="min-h-11 px-4 rounded-lg border border-border text-sm font-medium hover:bg-muted disabled:opacity-50">Discard</button>
                        <button type="button" @click="saveLevels" :disabled="busy" class="min-h-11 px-5 rounded-lg bg-primary text-primary-foreground text-sm font-medium hover:bg-primary/90 disabled:opacity-50 inline-flex items-center gap-2">
                            <svg v-if="busy" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            {{ busy ? 'Saving…' : 'Save Changes' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import {computed, onBeforeUnmount, onMounted, reactive, ref} from 'vue'
import {onBeforeRouteLeave} from 'vue-router'
import {checklistAPI, getApiErrorMessages} from '../services/api'
import {useDocumentRequirements} from '../composables/useDocumentRequirements'

const requirementOptions = [
    {value: 'none', label: 'Not needed', activeClass: 'bg-background text-foreground shadow-sm'},
    {value: 'optional', label: 'Optional', activeClass: 'bg-background text-primary shadow-sm'},
    {value: 'required', label: 'Compulsory', activeClass: 'bg-primary text-primary-foreground shadow-sm'},
]

const {load: reloadFormChecklist} = useDocumentRequirements()

const loading = ref(true)
const loadError = ref(null)
const busy = ref(false)
const liveMessage = ref('')
const saveError = ref(null)

const types = ref([])
const levels = ref([])
const drafts = reactive({}) // level id -> {label, examples, is_active, requirements: {typeKey: 'required'|'optional'}}
const selectedId = ref(null)

const addingLevel = ref(false)
const newLevel = reactive({label: '', examples: ''})
const newLevelError = ref(null)

const editingTypeId = ref(null)
const typeDraft = reactive({label: '', hint: ''})
const typeError = ref(null)
const newType = reactive({label: '', hint: ''})
const newTypeError = ref(null)

const snapshot = (level) => ({
    label: level.label,
    examples: level.examples || '',
    is_active: level.is_active,
    requirements: {...level.requirements},
})

const draftOf = (level) => drafts[level.id] || snapshot(level)
// Key order is irrelevant: compare a sorted form so toggling a document back and forth is not a change
const canonical = (draft) => JSON.stringify({...draft, requirements: Object.entries(draft.requirements).sort()})
const isDirty = (level) => !!drafts[level.id] && canonical(drafts[level.id]) !== canonical(snapshot(level))
const dirtyLevels = computed(() => levels.value.filter(isDirty))

const selected = computed(() => levels.value.find(level => level.id === selectedId.value))
const selectedDraft = computed(() => {
    const level = selected.value
    if (!level) return null
    if (!drafts[level.id]) drafts[level.id] = snapshot(level)
    return drafts[level.id]
})

const countOf = (level, requirement) => {
    const active = new Set(types.value.filter(t => t.is_active).map(t => t.key))
    return Object.entries(draftOf(level).requirements).filter(([key, value]) => value === requirement && active.has(key)).length
}

// Active types, plus any retired type this level still lists (so it can be cleared)
const typesForLevel = computed(() => types.value.filter(type => type.is_active || selectedDraft.value?.requirements[type.key]))

const requirementOf = (key) => selectedDraft.value?.requirements[key] || 'none'
const setRequirement = (key, value) => {
    const requirements = {...selectedDraft.value.requirements}
    if (value === 'none') delete requirements[key]
    else requirements[key] = value
    selectedDraft.value.requirements = requirements
}

const applyChecklist = (data) => {
    types.value = data.types
    levels.value = data.levels.map(level => ({...level, requirements: Array.isArray(level.requirements) ? {} : level.requirements}))
    if (!levels.value.some(level => level.id === selectedId.value)) selectedId.value = levels.value[0]?.id ?? null
}

const announce = (message) => {
    liveMessage.value = ''
    requestAnimationFrame(() => { liveMessage.value = message })
}

const afterChange = (response) => {
    applyChecklist(response.data.data)
    announce(response.data.message)
    reloadFormChecklist(true) // the application forms read the same checklist
}

const load = async () => {
    loading.value = true
    loadError.value = null
    try {
        applyChecklist((await checklistAPI.get()).data.data)
    } catch (err) {
        loadError.value = getApiErrorMessages(err, {fallback: 'Could not load the checklist'}).join(' ')
    } finally {
        loading.value = false
    }
}

const saveLevels = async () => {
    busy.value = true
    saveError.value = null
    try {
        for (const level of dirtyLevels.value) {
            const draft = drafts[level.id]
            const sent = canonical(draft)
            const response = await checklistAPI.updateLevel(level.id, {
                label: draft.label, examples: draft.examples || null, is_active: draft.is_active, requirements: draft.requirements,
            })
            // Keep edits made while this save was in flight; they stay marked unsaved
            if (drafts[level.id] && canonical(drafts[level.id]) === sent) delete drafts[level.id]
            afterChange(response)
        }
        announce('Changes saved')
    } catch (err) {
        saveError.value = getApiErrorMessages(err, {fallback: 'Could not save the changes'}).join(' ')
    } finally {
        busy.value = false
    }
}

const discard = () => {
    Object.keys(drafts).forEach(id => delete drafts[id])
    saveError.value = null
    announce('Changes discarded')
}

const addLevel = async () => {
    busy.value = true
    newLevelError.value = null
    try {
        const response = await checklistAPI.addLevel({label: newLevel.label, examples: newLevel.examples || null})
        afterChange(response)
        selectedId.value = levels.value[levels.value.length - 1]?.id
        Object.assign(newLevel, {label: '', examples: ''})
        addingLevel.value = false
    } catch (err) {
        newLevelError.value = getApiErrorMessages(err, {fallback: 'Could not add the level'}).join(' ')
    } finally {
        busy.value = false
    }
}

const editType = (type) => {
    editingTypeId.value = type.id
    typeError.value = null
    Object.assign(typeDraft, {label: type.label, hint: type.hint || ''})
}

const saveType = async (type) => {
    busy.value = true
    typeError.value = null
    try {
        afterChange(await checklistAPI.updateType(type.id, {label: typeDraft.label, hint: typeDraft.hint || null}))
        editingTypeId.value = null
    } catch (err) {
        typeError.value = getApiErrorMessages(err, {fallback: 'Could not save the document type'}).join(' ')
    } finally {
        busy.value = false
    }
}

const toggleType = async (type) => {
    busy.value = true
    try {
        afterChange(await checklistAPI.updateType(type.id, {is_active: !type.is_active}))
    } catch (err) {
        newTypeError.value = getApiErrorMessages(err, {fallback: 'Could not update the document type'}).join(' ')
    } finally {
        busy.value = false
    }
}

const addType = async () => {
    busy.value = true
    newTypeError.value = null
    try {
        afterChange(await checklistAPI.addType({label: newType.label, hint: newType.hint || null}))
        Object.assign(newType, {label: '', hint: ''})
    } catch (err) {
        newTypeError.value = getApiErrorMessages(err, {fallback: 'Could not add the document type'}).join(' ')
    } finally {
        busy.value = false
    }
}

// Don't lose unsaved level edits by navigating away
const warnOnUnload = (event) => {
    if (dirtyLevels.value.length) {
        event.preventDefault()
        event.returnValue = ''
    }
}
onBeforeRouteLeave(() => !dirtyLevels.value.length || window.confirm('You have unsaved checklist changes. Leave without saving?'))

onMounted(() => {
    load()
    window.addEventListener('beforeunload', warnOnUnload)
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnOnUnload))
</script>
