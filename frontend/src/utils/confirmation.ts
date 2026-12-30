export const isConfirmationCancelled = (error: unknown): boolean =>
  error === 'cancel' || error === 'close'
