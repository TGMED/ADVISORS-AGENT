import {reactive} from 'vue'
import {documentsAPI, getApiErrorMessages} from '../services/api'

// Loaded once and shared: the document types and what each study level requires.
const state = reactive({types: [], levels: [], loaded: false, loading: false, error: null})
let request = null

export function useDocumentRequirements() {
    const load = (force = false) => {
        if (request && !force) return request
        state.loading = true
        state.error = null
        request = documentsAPI.requirements()
            .then((response) => {
                state.types = response.data.data.types
                state.levels = response.data.data.levels
                state.loaded = true
            })
            .catch((err) => {
                state.error = getApiErrorMessages(err, {fallback: 'Could not load the document checklist'}).join(' ')
                request = null
            })
            .finally(() => {
                state.loading = false
            })
        return request
    }

    const typeOf = (value) => state.types.find((type) => type.value === value)
    const typeLabel = (value) => typeOf(value)?.label || 'Other'
    const levelOf = (value) => state.levels.find((level) => level.value === value)

    return {state, load, typeOf, typeLabel, levelOf}
}
