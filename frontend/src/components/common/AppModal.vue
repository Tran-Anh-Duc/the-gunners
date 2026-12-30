<script setup lang="ts">
import { Check, Close, Files } from '@element-plus/icons-vue'

const props = withDefaults(
  defineProps<{
    modelValue: boolean
    title?: string
    subtitle?: string
    variant?: 'default' | 'metadata'
    width?: string
    loading?: boolean
    destroyOnClose?: boolean
    closeOnClickModal?: boolean
  }>(),
  {
    title: '',
    subtitle: '',
    variant: 'default',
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
    :show-close="variant !== 'metadata'"
    :destroy-on-close="destroyOnClose"
    :close-on-click-modal="closeOnClickModal"
    :class="['app-modal', { 'app-modal--metadata': variant === 'metadata' }]"
    @close="handleClose"
  >
    <template v-if="variant === 'metadata'" #header>
      <div class="app-modal__metadata-header">
        <div class="app-modal__metadata-icon">
          <el-icon><Files /></el-icon>
        </div>
        <div class="app-modal__metadata-copy">
          <h2>{{ title }}</h2>
          <p>{{ subtitle }}</p>
        </div>
        <el-button
          class="app-modal__metadata-close"
          link
          :icon="Close"
          aria-label="Đóng"
          @click="handleClose"
        />
      </div>
    </template>

    <slot />

    <template #footer>
      <slot name="footer">
        <el-button @click="handleCancel">Huỷ</el-button>
        <el-button type="primary" :loading="loading" @click="handleConfirm">
          <el-icon><Check /></el-icon>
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

:deep(.app-modal--metadata.el-dialog) {
  width: min(850px, calc(100vw - 32px)) !important;
  border-radius: 14px;
  overflow: hidden;
}

:deep(.app-modal--metadata .el-dialog__header) {
  margin: 0;
  padding: 0;
}

:deep(.app-modal--metadata .el-dialog__body) {
  max-height: min(70vh, 720px);
  padding: 24px 28px 28px;
}

:deep(.app-modal--metadata .el-dialog__footer) {
  display: block;
  padding: 0;
  background: #f8fafc;
}

.app-modal__metadata-header {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
  min-height: 92px;
  padding: 20px 28px;
  background: #eff6ff;
}

.app-modal__metadata-icon {
  display: grid;
  width: 64px;
  height: 64px;
  flex: 0 0 64px;
  place-items: center;
  border-radius: 16px;
  background: #dbeafe;
  color: var(--color-primary);
}

.app-modal__metadata-icon :deep(.el-icon) {
  font-size: 34px;
}

.app-modal__metadata-copy h2 {
  margin: 0;
  color: #172554;
  font-size: 22px;
  font-weight: 700;
  line-height: 1.25;
}

.app-modal__metadata-copy p {
  margin: 8px 0 0;
  color: var(--color-text-secondary);
  font-size: 14px;
  line-height: 1.4;
}

.app-modal__metadata-close {
  position: absolute;
  top: 28px;
  right: 24px;
  width: 36px;
  height: 36px;
  padding: 0;
  color: var(--color-primary);
  font-size: 25px;
}

:deep(.app-modal--metadata .el-form) {
  display: grid;
  grid-template-columns: 145px minmax(0, 1fr);
  gap: 18px 24px;
}

:deep(.app-modal--metadata .el-form-item) {
  display: grid;
  grid-column: 1 / -1;
  grid-template-columns: 145px minmax(0, 1fr);
  align-items: center;
  margin: 0;
}

:deep(.app-modal--metadata .el-form-item__label) {
  display: flex;
  align-items: center;
  height: 42px;
  padding: 0;
  color: var(--color-text-primary);
  font-size: 15px;
  font-weight: 700;
}

:deep(.app-modal--metadata .el-form-item__content) {
  min-width: 0;
  margin-left: 0 !important;
}

:deep(.app-modal--metadata .el-input),
:deep(.app-modal--metadata .el-select) {
  width: 100%;
}

:deep(.app-modal--metadata .el-input__wrapper),
:deep(.app-modal--metadata .el-select__wrapper) {
  min-height: 42px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  box-shadow: none;
}

:deep(.app-modal--metadata .el-input__wrapper.is-focus),
:deep(.app-modal--metadata .el-select__wrapper.is-focused) {
  border-color: var(--color-primary);
  box-shadow: 0 0 0 2px rgb(37 99 235 / 0.12);
}

:deep(.app-modal--metadata .el-textarea__inner) {
  min-height: 92px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  box-shadow: none;
  resize: vertical;
}

:deep(.app-modal--metadata .el-form-item__content > .el-button),
:deep(.app-modal--metadata .el-form-item__content > .el-tag) {
  justify-self: start;
}

:deep(.app-modal--metadata .el-dialog__footer > .el-button),
:deep(.app-modal--metadata .el-dialog__footer .el-button) {
  min-width: 92px;
  height: 40px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 600;
}

:deep(.app-modal--metadata .el-dialog__footer) {
  text-align: right;
  padding: 20px 28px;
  border-top: 1px solid #e2e8f0;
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

  :deep(.app-modal--metadata .el-dialog__body) {
    padding: 20px 18px;
  }

  :deep(.app-modal--metadata .el-form) {
    display: block;
  }

  :deep(.app-modal--metadata .el-form-item) {
    display: block;
    margin-bottom: 16px;
  }

  :deep(.app-modal--metadata .el-form-item__label) {
    height: auto;
    margin-bottom: 6px;
  }

  .app-modal__metadata-header {
    min-height: 78px;
    padding: 16px 18px;
  }

  .app-modal__metadata-icon {
    width: 48px;
    height: 48px;
    flex-basis: 48px;
    border-radius: 12px;
  }

  .app-modal__metadata-icon :deep(.el-icon) {
    font-size: 26px;
  }

  .app-modal__metadata-copy h2 {
    font-size: 18px;
  }

  .app-modal__metadata-copy p {
    margin-top: 4px;
    font-size: 12px;
  }

  .app-modal__metadata-close {
    top: 20px;
    right: 12px;
  }

  :deep(.app-modal--metadata .el-dialog__footer) {
    padding: 14px 18px;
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
