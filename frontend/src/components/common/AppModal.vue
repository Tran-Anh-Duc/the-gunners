<script setup lang="ts">
const props = withDefaults(
  defineProps<{
    modelValue: boolean
    title?: string
    width?: string
    loading?: boolean
    destroyOnClose?: boolean
    closeOnClickModal?: boolean
  }>(),
  {
    title: '',
    width: '50%',
    loading: false,
    destroyOnClose: false,
    closeOnClickModal: false,
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: boolean): void
  (e: 'close'): void
  (e: 'cancel'): void
  (e: 'confirm'): void
}>()

const handleClose = () => {
  emit('update:modelValue', false)
  emit('close')
}

const handleCancel = () => {
  emit('update:modelValue', false)
  emit('cancel')
}

const handleConfirm = () => {
  emit('confirm')
}
</script>

<template>
  <el-dialog
    :model-value="modelValue"
    :title="title"
    :width="width"
    :destroy-on-close="destroyOnClose"
    :close-on-click-modal="closeOnClickModal"
    class="app-modal"
    @close="handleClose"
  >
    <slot />

    <template #footer>
      <slot name="footer">
        <el-button @click="handleCancel">Huỷ</el-button>
        <el-button type="primary" :loading="loading" @click="handleConfirm">
          Xác nhận
        </el-button>
      </slot>
    </template>
  </el-dialog>
</template>

<style scoped>
:deep(.el-dialog) {
  box-sizing: border-box;
  max-width: min(720px, calc(100vw - 32px));
  min-width: 0;
  border-radius: var(--radius-modal);
  box-shadow: var(--shadow-modal);
  overflow: hidden;
}

:deep(.el-dialog__header) {
  margin-right: 0;
  padding: var(--space-6) var(--space-6) var(--space-3);
  border-bottom: 1px solid var(--color-border-subtle);
}

:deep(.el-dialog__title) {
  color: var(--color-text-primary);
  font-size: var(--font-size-section-title);
  font-weight: var(--font-weight-semibold);
  line-height: 1.4;
}

:deep(.el-dialog__body) {
  max-height: min(70vh, 720px);
  padding: var(--space-4) var(--space-6) var(--space-6);
  overflow-x: hidden;
  overflow-y: auto;
}

:deep(.el-dialog__footer) {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
  padding: var(--space-4) var(--space-6);
  border-top: 1px solid var(--color-border-subtle);
}

:deep(.el-dialog__footer .el-button + .el-button) {
  margin-left: 0;
}

@media (max-width: 768px) {
  :deep(.el-dialog) {
    width: calc(100vw - 32px) !important;
    max-width: none;
    margin: 6vh auto 0;
  }

  :deep(.el-dialog__header),
  :deep(.el-dialog__body),
  :deep(.el-dialog__footer) {
    padding-left: var(--space-4);
    padding-right: var(--space-4);
  }
}

@media (max-width: 360px) {
  :deep(.el-dialog) {
    width: calc(100vw - 16px) !important;
  }

  :deep(.el-dialog__footer) {
    justify-content: stretch;
  }

  :deep(.el-dialog__footer .el-button) {
    flex: 1 1 auto;
  }
}
</style>
