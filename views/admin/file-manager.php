<?php ob_start(); ?>

<style>
    .btn-icon {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        color: var(--text-2);
        background: transparent;
        border: none;
        cursor: pointer;
        transition: all 0.2s ease;
        text-decoration: none;
    }
    .btn-icon:hover {
        background: var(--surface-2);
        color: var(--accent-ink);
    }
    .btn-icon-danger:hover {
        background: var(--error-soft);
        color: var(--error);
    }
    .dark .btn-icon-danger:hover {
        background: rgba(239, 68, 68, 0.15);
    }
    .modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.6);
        backdrop-filter: blur(2px);
        z-index: 1000;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    .modal-card {
        width: 100%;
        max-width: 450px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 12px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        overflow: hidden;
    }
    .conflict-list {
        max-height: 150px;
        overflow-y: auto;
        background: var(--surface-2);
        border: 1px solid var(--border);
        border-radius: 6px;
        padding: 8px 12px;
        margin-top: 12px;
        font-family: monospace;
        font-size: 12px;
    }
    .conflict-item {
        padding: 4px 0;
        color: var(--error);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .upload-dropzone {
        border: 2px dashed var(--border);
        border-radius: 12px;
        padding: 40px 20px;
        text-align: center;
        transition: all 0.2s ease;
        background: var(--surface-2);
        cursor: pointer;
    }
    .upload-dropzone:hover, .upload-dropzone.dragover {
        border-color: var(--accent);
        background: var(--accent-soft);
        color: var(--accent-ink);
    }
    .upload-dropzone i {
        font-size: 32px;
        margin-bottom: 12px;
        display: block;
        opacity: 0.5;
    }

    /* Responsive Header & Actions */
    .card-header-flex {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        background: var(--surface-2);
        padding: 12px 20px;
        border-bottom: 1px solid var(--border);
    }
    .header-actions {
        display: flex;
        gap: 8px;
        align-items: center;
    }
    .bulk-bar-flex {
        display: flex;
        background: var(--surface);
        border-bottom: 1px solid var(--border);
        padding: 12px 20px;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
    }

    @media (max-width: 992px) {
        .card-header-flex {
            flex-direction: column;
            align-items: stretch;
            padding: 16px;
        }
        .header-actions {
            justify-content: flex-start;
            flex-wrap: wrap;
        }
        .header-actions .btn {
            flex: 1;
            min-width: calc(33.33% - 8px);
            justify-content: center;
            padding: 8px !important;
        }
        .bulk-bar-flex {
            flex-direction: column;
            align-items: stretch;
            gap: 12px;
        }
    }

    @media (max-width: 640px) {
        .btn-text {
            display: none;
        }
        .header-actions .btn {
            min-width: 40px;
            flex: 1;
        }
        .breadcrumb-container {
            font-size: 13px;
            word-break: break-all;
        }
    }
</style>

<div class="page">
    <div class="page-header" style="margin-bottom: 32px;">
        <div>
            <h1 class="page-title" style="font-size: 28px;">File manager</h1>
            <div class="page-desc">Browse and manage project files.</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div class="breadcrumb-container" style="display: flex; align-items: center; gap: 8px; font-family: monospace; font-size: 14px; flex-wrap: wrap;">
                <i class="fa-solid fa-folder-open" style="color: var(--accent-ink);"></i>
                <a href="<?= url('admin/file-manager') ?>" style="color: var(--text-2); text-decoration: none;">root</a>
                <?php if ($path): ?>
                    <?php 
                    $parts = explode('/', $path);
                    $currentPath = '';
                    foreach ($parts as $part): 
                        $currentPath = trim($currentPath . '/' . $part, '/');
                    ?>
                        <span style="color: var(--text-3);">/</span>
                        <a href="<?= url('admin/file-manager?path=' . urlencode($currentPath)) ?>" style="color: var(--text-2); text-decoration: none;"><?= htmlspecialchars($part) ?></a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="header-actions">
                <?php if ($path): ?>
                    <a href="<?= url('admin/file-manager?path=' . urlencode($parentPath)) ?>" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px; border: 1px solid var(--border);">
                        <i class="fa-solid fa-arrow-up"></i> <span class="btn-text">Up one level</span>
                    </a>
                <?php endif; ?>
                <button type="button" class="btn btn-primary" style="padding: 8px 16px; font-size: 12px;" onclick="document.getElementById('uploadModal').style.display = 'flex'">
                    <i class="fa-solid fa-cloud-arrow-up"></i> <span class="btn-text">Upload a file</span>
                </button>
                <button type="button" class="btn btn-ghost" style="padding: 8px 12px; font-size: 12px; border: 1px solid var(--border);" onclick="document.getElementById('newItemModal').style.display = 'flex'; setTimeout(function(){ var i = document.getElementById('newItemName'); if (i) i.focus(); }, 50)">
                    <i class="fa-solid fa-plus"></i> <span class="btn-text">New</span>
                </button>
                <button type="button" class="btn btn-ghost" style="padding: 8px 12px; font-size: 12px; border: 1px solid var(--border);" onclick="refreshList(this)">
                    <i class="fa-solid fa-sync"></i> <span class="btn-text">Refresh</span>
                </button>
                <?php if ($path === '.trash' || str_starts_with($path, '.trash/')): ?>
                    <button type="button" class="btn btn-ghost" style="padding: 8px 12px; font-size: 12px; border: 1px solid var(--error); color: var(--error);" onclick="confirmEmptyTrash()">
                        <i class="fa-solid fa-broom"></i> <span class="btn-text">Empty trash</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bulk Bar -->
        <div id="bulkBar" class="bulk-bar-flex">
            <div style="display: flex; align-items: center; gap: 16px;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer; user-select: none;">
                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                    Select all
                </label>
                <div style="height: 16px; width: 1px; background: var(--border);"></div>
                <span style="font-size: 13px; color: var(--text-2);"><span id="selectedCount">0</span> items <span class="btn-text">selected</span></span>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;" onclick="showBulkModal('zip')">
                    <i class="fa-solid fa-file-zipper"></i> <span class="btn-text">Compress</span>
                </button>
                <button type="button" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;" onclick="showBulkModal('copy')">
                    <i class="fa-solid fa-copy"></i> <span class="btn-text">Copy</span>
                </button>
                <button type="button" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px;" onclick="showBulkModal('move')">
                    <i class="fa-solid fa-file-export"></i> <span class="btn-text">Move</span>
                </button>
                <button type="button" class="btn btn-ghost" style="padding: 6px 12px; font-size: 12px; color: var(--error); border-color: rgba(239, 68, 68, 0.2);" onclick="showBulkModal('delete')">
                    <i class="fa-solid fa-trash-can"></i> <span class="btn-text">Delete</span>
                </button>
            </div>
        </div>

        <div class="card-body" style="padding: 0;">
            <div style="overflow-x: auto;">
                <form id="bulkForm" method="POST">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="current_path" value="<?= htmlspecialchars($path) ?>">
                    <input type="hidden" name="permanent" id="bulkPermanent" value="0">
                    <input type="hidden" name="zip_name" id="bulkZipName" value="">
                    <input type="hidden" name="target_dir" id="bulkTargetDir" value="">
                    
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="border-bottom: 1px solid var(--border); background: var(--surface-2);">
                                <th class="bulk-col" style="width: 40px; padding: 12px 20px;"></th>
                                <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Name</th>
                                <?php if ($path === '.trash' || str_starts_with($path, '.trash/')): ?>
                                    <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-2);">Original path</th>
                                <?php endif; ?>
                                <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Size</th>
                                <th style="padding: 12px 20px; text-align: left; font-size: 11px; color: var(--text-3); text-transform: uppercase;">
                                    <?= ($path === '.trash' || str_starts_with($path, '.trash/')) ? 'Deleted' : 'Modified' ?>
                                </th>
                                <th style="padding: 12px 20px; text-align: right; font-size: 11px; color: var(--text-3); text-transform: uppercase;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="<?= ($path === '.trash' || str_starts_with($path, '.trash/')) ? 6 : 5 ?>" style="padding: 40px; text-align: center; color: var(--text-3); font-style: italic;">
                                        Empty directory.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($items as $item): ?>
                                    <tr style="border-bottom: 1px solid var(--border);">
                                        <td class="bulk-col" style="padding: 14px 20px;">
                                            <input type="checkbox" name="paths[]" value="<?= htmlspecialchars($item['relative_path']) ?>" class="item-check" onchange="updateSelectedCount()">
                                        </td>
                                        <td style="padding: 14px 20px; font-size: 13px;">
                                        <?php if ($item['is_dir']): ?>
                                            <a href="<?= url('admin/file-manager?path=' . urlencode($item['relative_path'])) ?>" style="color: var(--text); font-weight: 600; text-decoration: none; display: flex; align-items: center; gap: 8px;">
                                                <i class="fa-solid fa-folder" style="color: #fbbf24;"></i>
                                                <?= htmlspecialchars($item['name']) ?>
                                            </a>
                                        <?php else: ?>
                                            <div style="color: var(--text-2); display: flex; align-items: center; gap: 8px;">
                                                <i class="fa-regular fa-file" style="color: var(--text-3);"></i>
                                                <?= htmlspecialchars($item['name']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($path === '.trash' || str_starts_with($path, '.trash/')): ?>
                                        <td style="padding: 14px 20px; font-size: 12px; color: var(--text-3); font-family: monospace;">
                                            <?= htmlspecialchars($item['origin'] ?? 'Unknown') ?>
                                        </td>
                                    <?php endif; ?>
                                    <td style="padding: 14px 20px; font-size: 13px; color: var(--text-2);">
                                        <?php if ($item['is_dir']): ?>
                                            <button type="button" class="btn-icon" title="Calculate folder size"
                                                    style="width:auto; height:26px; padding:0 8px; gap:6px; font-size:12px;"
                                                    onclick="calcFolderSize(this, <?= htmlspecialchars(json_encode($item['relative_path'])) ?>)">
                                                <i class="fa-solid fa-magnifying-glass"></i>
                                                <span class="folder-size-val" style="color: var(--text-3);">—</span>
                                            </button>
                                        <?php else: ?>
                                            <?= number_format($item['size'] / 1024, 1) ?> KB
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 14px 20px; font-size: 13px; color: var(--text-2);">
                                        <?= ($path === '.trash' || str_starts_with($path, '.trash/')) ? htmlspecialchars($item['deleted_at'] ?? local_date($item['modified'], 'Y-m-d H:i')) : local_date($item['modified'], 'Y-m-d H:i') ?>
                                    </td>
                                    <td style="padding: 14px 20px; text-align: right;">
                                        <div style="display: flex; gap: 4px; justify-content: flex-end;">
                                            <?php if (!$item['is_dir']): ?>
                                                <?php
                                                $ext = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
                                                $mediaExtensions = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'mp3', 'wav', 'ogg', 'mp4', 'webm', 'pdf'];
                                                $isMedia = in_array($ext, $mediaExtensions);
                                                // Binary / non-text files must not be opened in the text editor.
                                                $binaryExtensions = ['sqlite', 'db', 'sqlite3', 'zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'exe', 'dll', 'so', 'bin', 'dat', 'wasm', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'psd'];
                                                $isEditable = !$isMedia && !in_array($ext, $binaryExtensions);
                                                ?>

                                                <?php if (str_ends_with($item['name'], '.zip')): ?>
                                                    <button type="button" class="btn-icon" title="Extract ZIP"
                                                            onclick="showUnzipModal(<?= htmlspecialchars(json_encode($item['relative_path'])) ?>)">
                                                        <i class="fa-solid fa-box-open"></i>
                                                    </button>
                                                <?php endif; ?>

                                                <a href="<?= url('admin/file-manager/download?path=' . urlencode($item['relative_path'])) ?>" 
                                                   class="btn-icon" title="Download">
                                                    <i class="fa-solid fa-download"></i>
                                                </a>

                                                <?php if ($isMedia): ?>
                                                    <?php 
                                                    $viewPath = $item['relative_path'];
                                                    if (str_starts_with($viewPath, 'public/')) {
                                                        $viewPath = substr($viewPath, 7);
                                                    }
                                                    ?>
                                                    <a href="<?= htmlspecialchars(url($viewPath)) ?>" 
                                                       class="btn-icon" title="View" target="_blank">
                                                        <i class="fa-solid fa-eye"></i>
                                                    </a>
                                                <?php elseif ($isEditable): ?>
                                                    <a href="<?= url('admin/file-manager/edit?path=' . urlencode($item['relative_path'])) ?>"
                                                       class="btn-icon" title="Edit">
                                                        <i class="fa-solid fa-pencil"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <?php if (in_array($ext, ['sqlite', 'db', 'sqlite3'])): ?>
                                                    <a href="<?= url('admin/sqlite-explorer?file=' . urlencode($item['relative_path'])) ?>"
                                                       class="btn-icon" title="Open in SQLite explorer">
                                                        <i class="fa-solid fa-database"></i>
                                                    </a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <button type="button" class="btn-icon" title="Rename"
                                                    onclick="renameItem(<?= htmlspecialchars(json_encode($item['name'])) ?>, <?= htmlspecialchars(json_encode($item['relative_path'])) ?>)">
                                                <i class="fa-solid fa-i-cursor"></i>
                                            </button>
                                            <button type="button" class="btn-icon btn-icon-danger" title="Delete"
                                                    onclick="confirmDelete(<?= htmlspecialchars(json_encode($item['relative_path'])) ?>, '<?= $item['is_dir'] ? 'folder' : 'file' ?>')">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Upload Modal -->
<div id="uploadModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600;">Upload a file</h3>
            <p style="font-size: 13px; color: var(--text-3); margin-top: 4px;">Upload a file to the current directory.</p>
        </div>
        <form action="<?= url('admin/file-manager/upload') ?>" method="POST" enctype="multipart/form-data" id="uploadForm">
            <div style="padding: 24px;">
                <?php csrf_field(); ?>
                <input type="hidden" name="current_path" value="<?= htmlspecialchars($path) ?>">
                
                <div class="upload-dropzone" id="dropzone" onclick="document.getElementById('fileInput').click()">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                    <p id="dropzoneText">Click or drag file here to upload</p>
                    <input type="file" name="file" id="fileInput" style="display: none;" onchange="handleFileSelect(this)">
                </div>
            </div>
            <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('uploadModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary" id="uploadSubmitBtn" disabled>Upload</button>
            </div>
        </form>
    </div>
</div>

<!-- New Item Modal -->
<div id="newItemModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600;">Create new</h3>
            <p style="font-size: 13px; color: var(--text-3); margin-top: 4px;">Create a new file or folder in the current directory.</p>
        </div>
        <form action="<?= url('admin/file-manager/create') ?>" method="POST">
            <div style="padding: 24px;">
                <?php csrf_field(); ?>
                <input type="hidden" name="current_path" value="<?= htmlspecialchars($path) ?>">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label">Type</label>
                    <div style="display: flex; gap: 10px;">
                        <label style="flex:1; display:flex; align-items:center; justify-content:center; gap:8px; padding:10px 12px; border:1px solid var(--border); border-radius:8px; cursor:pointer; font-size:13px;">
                            <input type="radio" name="type" value="file" checked> <i class="fa-solid fa-file"></i> File
                        </label>
                        <label style="flex:1; display:flex; align-items:center; justify-content:center; gap:8px; padding:10px 12px; border:1px solid var(--border); border-radius:8px; cursor:pointer; font-size:13px;">
                            <input type="radio" name="type" value="folder"> <i class="fa-solid fa-folder"></i> Folder
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Name</label>
                    <input type="text" name="name" id="newItemName" class="form-input" placeholder="e.g. notes.txt or my-folder" required autocomplete="off">
                </div>
            </div>
            <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('newItemModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary">Create</button>
            </div>
        </form>
    </div>
</div>

<!-- Generic Action Modal -->
<div id="genericModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 id="modalTitle" style="font-size: 18px; font-weight: 600;">Action</h3>
            <p id="modalDesc" style="font-size: 13px; color: var(--text-3); margin-top: 4px;">Description of the action.</p>
        </div>
        <div style="padding: 24px;">
            <div id="modalInputContainer" class="form-group" style="margin-bottom: 16px; display: none;">
                <label id="modalInputLabel" class="form-label">Name</label>
                <input type="text" id="modalInput" class="form-input" autocomplete="off">
            </div>
            <div id="modalOptionsContainer" style="display: none;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; user-select: none;">
                    <input type="checkbox" id="modalPermanent" style="width: 16px; height: 16px;">
                    <span>Delete permanently (skip trash)</span>
                </label>
            </div>
        </div>
        <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
            <button type="button" class="btn btn-ghost" onclick="closeGenericModal()">Cancel</button>
            <button type="button" id="modalConfirmBtn" class="btn btn-primary">Confirm</button>
        </div>
    </div>
</div>

<!-- Conflict Modal -->
<div id="conflictModal" class="modal-backdrop">
    <div class="modal-card" style="max-width: 500px;">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600; color: var(--warning);">Some files are already here</h3>
            <p style="font-size: 13px; color: var(--text-3); margin-top: 4px;">The following items already exist at the destination. Would you like to overwrite them?</p>
        </div>
        <div style="padding: 24px;">
            <div id="conflictList" class="conflict-list">
                <!-- Conflicts injected here -->
            </div>
            <p style="font-size: 12px; color: var(--text-2); margin-top: 16px; font-style: italic;">Note: Files not listed above will be processed normally.</p>
        </div>
        <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
            <button type="button" class="btn btn-ghost" onclick="document.getElementById('conflictModal').style.display='none'">Cancel</button>
            <button type="button" id="conflictOverwriteBtn" class="btn btn-primary" style="background: #f59e0b; border-color: #f59e0b; color: #111827;">Replace them all</button>
        </div>
    </div>
</div>

<!-- Rename Modal -->
<div id="renameModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600;">Rename</h3>
        </div>
        <form action="<?= url('admin/file-manager/rename') ?>" method="POST">
            <div style="padding: 24px;">
                <?php csrf_field(); ?>
                <input type="hidden" name="path" id="renamePath">
                <div class="form-group">
                    <label class="form-label">New name</label>
                    <input type="text" name="new_name" id="renameInput" class="form-input" required>
                </div>
            </div>
            <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('renameModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary">Rename</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600; color: var(--error);">Delete?</h3>
            <p style="font-size: 13px; color: var(--text-3); margin-top: 4px;">Are you sure you want to delete this <span id="deleteType">item</span>?</p>
        </div>
        <form action="<?= url('admin/file-manager/delete') ?>" method="POST">
            <div style="padding: 24px;">
                <?php csrf_field(); ?>
                <input type="hidden" name="path" id="deletePath">
                <label id="permanentOption" style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; user-select: none;">
                    <input type="checkbox" name="permanent" value="1" style="width: 16px; height: 16px;">
                    <span>Delete permanently (skip trash)</span>
                </label>
            </div>
            <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('deleteModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: var(--error); border-color: var(--error);">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- Empty Trash Modal -->
<div id="emptyTrashModal" class="modal-backdrop">
    <div class="modal-card">
        <div style="padding: 24px; border-bottom: 1px solid var(--border);">
            <h3 style="font-size: 18px; font-weight: 600; color: var(--error);">Empty the trash?</h3>
            <p style="font-size: 13px; color: var(--text-3); margin-top: 4px;">This will permanently delete all files and folders currently in the trash.</p>
        </div>
        <form action="<?= url('admin/file-manager/empty-trash') ?>" method="POST">
            <div style="padding: 24px;">
                <?php csrf_field(); ?>
                <p style="font-size: 13px; color: var(--text-2);">This action cannot be undone.</p>
            </div>
            <div style="padding: 16px 24px; background: var(--surface-2); border-top: 1px solid var(--border); display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('emptyTrashModal').style.display='none'">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: var(--error); border-color: var(--error);">Empty trash</button>
            </div>
        </form>
    </div>
</div>

<script>
function handleFileSelect(input) {
    const btn = document.getElementById('uploadSubmitBtn');
    const text = document.getElementById('dropzoneText');
    if (input.files && input.files[0]) {
        btn.disabled = false;
        text.innerText = "Selected: " + input.files[0].name;
    } else {
        btn.disabled = true;
        text.innerText = "Click or drag file here to upload";
    }
}

// Drag & Drop Handling
const dropzone = document.getElementById('dropzone');
if (dropzone) {
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, e => {
            e.preventDefault();
            e.stopPropagation();
        }, false);
    });

    ['dragenter', 'dragover'].forEach(eventName => {
        dropzone.addEventListener(eventName, () => dropzone.classList.add('dragover'), false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, () => dropzone.classList.remove('dragover'), false);
    });

    dropzone.addEventListener('drop', e => {
        const dt = e.dataTransfer;
        const files = dt.files;
        document.getElementById('fileInput').files = files;
        handleFileSelect(document.getElementById('fileInput'));
    }, false);
}

function renameItem(oldName, path) {
    document.getElementById('renamePath').value = path;
    document.getElementById('renameInput').value = oldName;
    document.getElementById('renameModal').style.display = 'flex';
}

function confirmDelete(path, type) {
    document.getElementById('deletePath').value = path;
    document.getElementById('deleteType').innerText = type;
    const isTrash = path.startsWith('.trash');
    document.getElementById('permanentOption').style.display = isTrash ? 'none' : 'flex';
    document.getElementById('deleteModal').style.display = 'flex';
}

function confirmEmptyTrash() {
    document.getElementById('emptyTrashModal').style.display = 'flex';
}

function refreshList(btn) {
    const icon = btn.querySelector('i');
    icon.style.transition = 'transform 0.5s ease';
    icon.style.transform = 'rotate(360deg)';
    setTimeout(() => { window.location.reload(); }, 200);
}

// Global generic modal handling
let currentBulkActionType = null;
let currentUnzipPath = null;
let bypassConflictCheck = false;

function closeGenericModal() {
    document.getElementById('genericModal').style.display = 'none';
}

function showBulkModal(type) {
    const checked = document.querySelectorAll('.item-check:checked');
    if (checked.length === 0) {
        alert('Please select at least one item.');
        return;
    }

    currentBulkActionType = type;
    bypassConflictCheck = false;
    const modal = document.getElementById('genericModal');
    const title = document.getElementById('modalTitle');
    const desc = document.getElementById('modalDesc');
    const inputContainer = document.getElementById('modalInputContainer');
    const inputLabel = document.getElementById('modalInputLabel');
    const input = document.getElementById('modalInput');
    const optionsContainer = document.getElementById('modalOptionsContainer');
    const confirmBtn = document.getElementById('modalConfirmBtn');

    // Reset
    inputContainer.style.display = 'none';
    optionsContainer.style.display = 'none';
    input.value = '';
    confirmBtn.className = 'btn btn-primary';
    confirmBtn.style.background = '';
    confirmBtn.style.borderColor = '';

    if (type === 'delete') {
        title.innerText = checked.length === 1 ? 'Delete 1 item' : `Delete ${checked.length} items`;
        desc.innerText = 'Are you sure you want to delete the selected items?';
        const isTrash = <?= json_encode($path) ?>.startsWith('.trash');
        if (!isTrash) optionsContainer.style.display = 'block';
        confirmBtn.className = 'btn btn-primary btn-icon-danger';
        confirmBtn.style.background = 'var(--error)';
        confirmBtn.style.borderColor = 'var(--error)';
    } else if (type === 'zip') {
        title.innerText = 'Make a ZIP';
        desc.innerText = `Compressing ${checked.length} selected items into a ZIP archive.`;
        inputContainer.style.display = 'block';
        inputLabel.innerText = 'ZIP file name';
        input.value = 'archive.zip';
    } else if (type === 'copy' || type === 'move') {
        title.innerText = type === 'copy' ? 'Copy' : 'Move';
        desc.innerText = `${type === 'copy' ? 'Copying' : 'Moving'} ${checked.length} selected items to a new location.`;
        inputContainer.style.display = 'block';
        inputLabel.innerText = 'To this folder (from the top folder)';
        input.placeholder = 'e.g. uploads/images';
    }

    confirmBtn.onclick = executeBulkAction;
    modal.style.display = 'flex';
}

async function checkForConflicts(action, paths, target) {
    if (bypassConflictCheck) return [];
    
    const formData = new FormData();
    formData.append('_csrf', '<?= csrf() ?>');
    formData.append('action', action);
    formData.append('target', target);
    formData.append('current_path', <?= json_encode((string) $path, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    paths.forEach(p => formData.append('paths[]', p));

    try {
        const response = await fetch('<?= url("admin/file-manager/check-conflicts") ?>', {
            method: 'POST',
            body: formData
        });
        const data = await response.json();
        return data.conflicts || [];
    } catch (e) {
        console.error('Conflict check failed', e);
        return [];
    }
}

function showConflictModal(conflicts, onOverwrite) {
    const modal = document.getElementById('conflictModal');
    const list = document.getElementById('conflictList');
    list.innerHTML = '';
    
    conflicts.forEach(c => {
        const item = document.createElement('div');
        item.className = 'conflict-item';
        item.innerHTML = `<i class="fa-solid fa-triangle-exclamation"></i> <span>${c}</span>`;
        list.appendChild(item);
    });

    document.getElementById('conflictOverwriteBtn').onclick = () => {
        modal.style.display = 'none';
        bypassConflictCheck = true;
        onOverwrite();
    };

    modal.style.display = 'flex';
}

async function executeBulkAction() {
    const type = currentBulkActionType;
    const form = document.getElementById('bulkForm');
    const input = document.getElementById('modalInput').value;
    const permanent = document.getElementById('modalPermanent').checked;
    
    const checked = Array.from(document.querySelectorAll('.item-check:checked')).map(cb => cb.value);

    if (type !== 'delete') {
        const conflicts = await checkForConflicts(type, checked, input);
        if (conflicts.length > 0) {
            showConflictModal(conflicts, executeBulkAction);
            return;
        }
    }

    if (type === 'zip') {
        if (!input) { alert('Please enter a ZIP filename.'); return; }
        document.getElementById('bulkZipName').value = input;
        form.action = '<?= url("admin/file-manager/bulk-zip") ?>';
    } else if (type === 'copy' || type === 'move') {
        document.getElementById('bulkTargetDir').value = input;
        form.action = type === 'move' ? '<?= url("admin/file-manager/bulk-move") ?>' : '<?= url("admin/file-manager/bulk-copy") ?>';
    } else if (type === 'delete') {
        document.getElementById('bulkPermanent').value = permanent ? '1' : '0';
        form.action = '<?= url("admin/file-manager/bulk-delete") ?>';
    }

    form.submit();
}

function showUnzipModal(path) {
    currentUnzipPath = path;
    bypassConflictCheck = false;
    const modal = document.getElementById('genericModal');
    const title = document.getElementById('modalTitle');
    const desc = document.getElementById('modalDesc');
    const inputContainer = document.getElementById('modalInputContainer');
    const inputLabel = document.getElementById('modalInputLabel');
    const input = document.getElementById('modalInput');
    const optionsContainer = document.getElementById('modalOptionsContainer');
    const confirmBtn = document.getElementById('modalConfirmBtn');

    // Reset
    inputContainer.style.display = 'block';
    optionsContainer.style.display = 'none';
    input.value = '';
    input.placeholder = 'Leave empty for current folder';
    confirmBtn.className = 'btn btn-primary';
    confirmBtn.style.background = '';
    confirmBtn.style.borderColor = '';

    title.innerText = 'Extract ZIP';
    desc.innerText = 'Extract the contents of this archive.';
    inputLabel.innerText = 'To this folder (from the top folder)';

    confirmBtn.onclick = executeUnzip;
    modal.style.display = 'flex';
}

async function executeUnzip() {
    const target = document.getElementById('modalInput').value;
    
    const conflicts = await checkForConflicts('unzip', [currentUnzipPath], target);
    if (conflicts.length > 0) {
        showConflictModal(conflicts, executeUnzip);
        return;
    }

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '<?= url("admin/file-manager/unzip") ?>';
    
    const fields = {
        '_csrf': '<?= csrf() ?>',
        'path': currentUnzipPath,
        'target_dir': target
    };

    for (const [name, value] of Object.entries(fields)) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
}

// Bulk Mode UI Toggling
function toggleSelectAll(cb) {
    document.querySelectorAll('.item-check').forEach(itemCb => { itemCb.checked = cb.checked; });
    updateSelectedCount();
}

function updateSelectedCount() {
    const checked = document.querySelectorAll('.item-check:checked');
    document.getElementById('selectedCount').innerText = checked.length;
    const all = document.querySelectorAll('.item-check');
    document.getElementById('selectAll').checked = checked.length > 0 && checked.length === all.length;
}

function calcFolderSize(btn, path) {
    if (btn.dataset.loading === '1') return;
    btn.dataset.loading = '1';
    const icon = btn.querySelector('i');
    const span = btn.querySelector('.folder-size-val');
    const prevIcon = icon.className;
    icon.className = 'fa-solid fa-spinner fa-spin';
    span.innerText = '…';
    fetch('<?= url('admin/file-manager/folder-size') ?>?path=' + encodeURIComponent(path))
        .then(r => r.json())
        .then(d => {
            icon.className = prevIcon;
            btn.dataset.loading = '0';
            if (d && d.human) {
                span.innerText = d.human;
                span.style.color = 'var(--text)';
            } else {
                span.innerText = (d && d.error) ? 'error' : '?';
            }
        })
        .catch(() => {
            icon.className = prevIcon;
            btn.dataset.loading = '0';
            span.innerText = 'error';
        });
}
</script>

<?php $content = ob_get_clean(); ?>
<?php require __DIR__ . '/../layout.php'; ?>
