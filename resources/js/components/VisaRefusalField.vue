<template>
    <div class="space-y-6">
        <fieldset :aria-describedby="shown.has_visa_refusal ? `${idPrefix}_answer_error` : undefined">
            <legend class="text-sm font-medium mb-3">
                Has the student ever been refused a visa? <span class="text-red-500" aria-hidden="true">*</span>
                <span class="block mt-1 font-normal text-muted-foreground">For any country, not only the one the student is applying to.</span>
            </legend>
            <div class="grid grid-cols-2 gap-3 max-w-md">
                <label v-for="(option, i) in options" :key="String(option.value)"
                       class="min-h-12 px-4 rounded-lg border flex items-center gap-3 cursor-pointer transition-colors duration-150 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-primary"
                       :class="hasRefusal === option.value ? 'border-primary bg-primary/5' : (shown.has_visa_refusal ? 'border-red-500' : 'border-border hover:bg-muted')">
                    <input type="radio" :name="`${idPrefix}_has_visa_refusal`" :value="option.value" :checked="hasRefusal === option.value"
                           :ref="el => { if (i === 0) firstRadio = el }"
                           @change="$emit('update:hasRefusal', option.value)"
                           class="size-4 accent-[var(--color-primary)]"/>
                    <span class="text-sm font-medium">{{ option.label }}</span>
                </label>
            </div>
            <p v-if="shown.has_visa_refusal" :id="`${idPrefix}_answer_error`" class="mt-2 text-sm text-red-500">{{ shown.has_visa_refusal }}</p>
        </fieldset>

        <div v-if="hasRefusal === true" class="space-y-2 max-w-2xl">
            <label :for="`${idPrefix}_visa_refusal_details`" class="text-sm font-medium">Refusal Details <span class="text-red-500" aria-hidden="true">*</span></label>
            <textarea :id="`${idPrefix}_visa_refusal_details`" ref="detailsInput" :value="details" @input="$emit('update:details', $event.target.value)"
                      :name="`${idPrefix}_visa_refusal_details`" rows="4" maxlength="2000"
                      :aria-invalid="shown.visa_refusal_details ? 'true' : 'false'"
                      :aria-describedby="shown.visa_refusal_details ? `${idPrefix}_details_error` : `${idPrefix}_details_help`"
                      placeholder="e.g. United Kingdom, March 2023, Student visa refused: funds not shown for 28 days…"
                      class="w-full px-4 py-3 bg-input border rounded-lg resize-y focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                      :class="shown.visa_refusal_details ? 'border-red-500' : 'border-border'"></textarea>
            <p v-if="shown.visa_refusal_details" :id="`${idPrefix}_details_error`" class="text-sm text-red-500">{{ shown.visa_refusal_details }}</p>
            <p v-else :id="`${idPrefix}_details_help`" class="text-sm text-muted-foreground">
                For each refusal: the country, when it happened, the type of visa and the reason on the refusal letter.
                <span class="tabular-nums">{{ details.length }}/2000</span>
            </p>
        </div>
    </div>
</template>

<script setup>
import {computed, nextTick, ref} from 'vue'

const props = defineProps({
    hasRefusal: {type: [Boolean, null], default: null}, // null until answered (a plain Boolean prop would turn null into false)
    details: {type: String, default: ''},
    errors: {type: Object, default: () => ({})},
    idPrefix: {type: String, default: 'visa'},
})
defineEmits(['update:hasRefusal', 'update:details'])

const options = [{value: true, label: 'Yes'}, {value: false, label: 'No'}]

// An error disappears as soon as the agent fixes what it was about
const shown = computed(() => ({
    has_visa_refusal: props.hasRefusal === null ? props.errors.has_visa_refusal : null,
    visa_refusal_details: props.hasRefusal === true && !props.details.trim() ? props.errors.visa_refusal_details : null,
}))
let firstRadio = null
const detailsInput = ref(null)

/** Client-side check before submitting. Returns field errors ({} when complete) and focuses the first problem. */
const check = async () => {
    const errors = {}
    if (props.hasRefusal === null) errors.has_visa_refusal = 'Say whether the student has ever been refused a visa.'
    else if (props.hasRefusal && !props.details.trim()) errors.visa_refusal_details = 'Describe the refusal: the country, the year and the reason given.'

    await nextTick()
    const target = errors.has_visa_refusal ? firstRadio : errors.visa_refusal_details ? detailsInput.value : null
    if (target) {
        target.scrollIntoView({block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'})
        target.focus({preventScroll: true})
    }
    return errors
}

defineExpose({check})
</script>
