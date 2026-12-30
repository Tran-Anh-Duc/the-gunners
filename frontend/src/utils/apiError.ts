export type ApiFieldErrors = Record<string, string[]>

type ApiErrorData = {
  message?: string
  error?: string
  errors?: unknown
  data?: unknown
}

export type NormalizedApiError = {
  status?: number
  message: string
  fieldErrors: ApiFieldErrors
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value)

const normalizeMessages = (value: unknown): string[] => {
  if (typeof value === 'string' && value.trim()) {
    return [value]
  }

  if (Array.isArray(value)) {
    return value.flatMap(normalizeMessages)
  }

  return []
}

const extractFieldErrors = (value: unknown): ApiFieldErrors => {
  if (!isRecord(value)) {
    return {}
  }

  return Object.entries(value).reduce<ApiFieldErrors>((errors, [field, messages]) => {
    const normalized = normalizeMessages(messages)
    if (normalized.length > 0) {
      errors[field.replace(/\[(\d+)\]/g, '.$1')] = normalized
    }
    return errors
  }, {})
}

export const normalizeApiErrorData = (
  data: unknown,
  status: number | undefined,
  fallback: string,
): NormalizedApiError => {
  const errorData = isRecord(data) ? (data as ApiErrorData) : undefined
  const nestedData = isRecord(errorData?.data) ? errorData.data : undefined
  const fieldErrors = extractFieldErrors(
    errorData?.errors ??
      (isRecord(nestedData) && 'errors' in nestedData ? nestedData.errors : nestedData),
  )

  return {
    status,
    message:
      (typeof errorData?.message === 'string' && errorData.message) ||
      (typeof errorData?.error === 'string' && errorData.error) ||
      fallback,
    fieldErrors,
  }
}
