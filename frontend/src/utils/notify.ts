import axios from 'axios'
import { normalizeApiErrorData } from '@/utils/apiError.ts'
import type { NormalizedApiError } from '@/utils/apiError.ts'
export type { ApiFieldErrors, NormalizedApiError } from '@/utils/apiError.ts'

export const normalizeApiError = (
	error: unknown,
	fallback: string,
): NormalizedApiError => {
	if (!axios.isAxiosError(error)) {
		return { message: fallback, fieldErrors: {} }
	}

	return normalizeApiErrorData(error.response?.data, error.response?.status, fallback)
}

export const getApiErrorMessage = (error: unknown, fallback: string): string => {
	return normalizeApiError(error, fallback).message
}
