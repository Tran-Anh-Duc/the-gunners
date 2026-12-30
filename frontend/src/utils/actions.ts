import { ElMessage, ElMessageBox } from 'element-plus'
import { getApiErrorMessage } from '@/utils/notify.ts'
import { isConfirmationCancelled } from '@/utils/confirmation'

export const runConfirmedAction = async (
	message: string,
	action: () => Promise<void>,
	successMessage: string,
	errorFallback: string,
): Promise<boolean> => {
	try {
		await ElMessageBox.confirm(message, 'Xác nhận thao tác', {
			type: 'warning',
			confirmButtonText: 'Xác nhận',
			cancelButtonText: 'Hủy',
		})
		await action()
		ElMessage.success(successMessage)
		return true
	} catch (error) {
		if (isConfirmationCancelled(error)) {
			return false
		}

		ElMessage.error(getApiErrorMessage(error, errorFallback))
		return false
	}
}
