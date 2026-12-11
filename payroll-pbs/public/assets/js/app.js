document.addEventListener('DOMContentLoaded', function () {
  const sidebarToggle = document.getElementById('pbsSidebarToggle');
  const sidebar = document.getElementById('pbsSidebar');

  if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', function () {
      sidebar.classList.toggle('show');
    });
  }

  // Modal informasi untuk menu Phase 4+
  const phaseModalEl = document.getElementById('pbsNextPhaseModal');
  if (phaseModalEl && typeof bootstrap !== 'undefined') {
    const phaseModal = new bootstrap.Modal(phaseModalEl);
    const modalModuleName = document.getElementById('pbsNextPhaseModuleName');
    const modalModuleTarget = document.getElementById('pbsNextPhaseTarget');

    document.querySelectorAll('[data-next-phase]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        e.preventDefault();
        if (modalModuleName) {
          modalModuleName.textContent = el.getAttribute('data-module-name') || 'Modul';
        }
        if (modalModuleTarget) {
          modalModuleTarget.textContent = el.getAttribute('data-next-phase') || 'Phase 4+';
        }
        phaseModal.show();
      });
    });
  }

  // Inisialisasi DataTables pada tabel karyawan
  const employeesTable = document.getElementById('pbsEmployeesTable');
  if (employeesTable && typeof window.jQuery !== 'undefined' && typeof window.jQuery.fn.DataTable !== 'undefined') {
    window.jQuery(employeesTable).DataTable({
      pageLength: 15,
      lengthMenu: [10, 15, 25, 50, 100],
      order: [[0, 'asc']],
      columnDefs: [
        { orderable: false, targets: [1, 10] }
      ],
      language: {
        search: 'Cari:',
        lengthMenu: 'Tampilkan _MENU_ data',
        info: 'Menampilkan _START_ s.d. _END_ dari _TOTAL_ karyawan',
        infoEmpty: 'Tidak ada data karyawan',
        zeroRecords: 'Tidak ada data yang cocok',
        paginate: {
          first: 'Awal',
          last: 'Akhir',
          next: 'Berikutnya',
          previous: 'Sebelumnya'
        }
      }
    });
  }

  // Toggle wajib tanggal berakhir kontrak saat PKWT dipilih
  const contractTypeEl = document.getElementById('contract_type');
  const contractEndEl = document.getElementById('contract_end_date');
  const contractEndReqMark = document.getElementById('pbsContractEndRequiredMark');

  function syncContractEndState() {
    if (!contractTypeEl || !contractEndEl) return;
    if (contractTypeEl.value === 'PKWT') {
      contractEndEl.required = true;
      contractEndEl.disabled = false;
      if (contractEndReqMark) contractEndReqMark.classList.remove('d-none');
    } else if (contractTypeEl.value === 'PKWTT') {
      contractEndEl.required = false;
      contractEndEl.value = '';
      contractEndEl.disabled = true;
      if (contractEndReqMark) contractEndReqMark.classList.add('d-none');
    } else {
      contractEndEl.required = false;
      contractEndEl.disabled = false;
      if (contractEndReqMark) contractEndReqMark.classList.add('d-none');
    }
  }

  if (contractTypeEl) {
    syncContractEndState();
    contractTypeEl.addEventListener('change', syncContractEndState);
  }

  // Modal konfirmasi arsip karyawan
  const archiveModalEl = document.getElementById('pbsArchiveEmployeeModal');
  if (archiveModalEl && typeof bootstrap !== 'undefined') {
    const archiveModal = new bootstrap.Modal(archiveModalEl);
    const archiveForm = document.getElementById('pbsArchiveEmployeeForm');
    const archiveName = document.getElementById('pbsArchiveEmployeeName');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-archive-employee');
      if (!btn) return;
      if (archiveForm) archiveForm.action = btn.getAttribute('data-action-url') || '';
      if (archiveName) archiveName.textContent = btn.getAttribute('data-employee-name') || '-';
      archiveModal.show();
    });
  }

  // Modal edit rekening bank
  const editBankModalEl = document.getElementById('pbsEditBankModal');
  if (editBankModalEl && typeof bootstrap !== 'undefined') {
    const editBankModal = new bootstrap.Modal(editBankModalEl);
    const editBankForm = document.getElementById('pbsEditBankForm');
    const bankNameInput = document.getElementById('edit_bank_name');
    const holderNameInput = document.getElementById('edit_holder_name');
    const accNumInput = document.getElementById('edit_account_number');
    const isActiveInput = document.getElementById('edit_is_active');
    const isPrimaryInput = document.getElementById('edit_is_primary');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-edit-bank');
      if (!btn) return;
      if (editBankForm) editBankForm.action = btn.getAttribute('data-action-url') || '';
      if (bankNameInput) bankNameInput.value = btn.getAttribute('data-bank-name') || '';
      if (holderNameInput) holderNameInput.value = btn.getAttribute('data-holder-name') || '';
      if (accNumInput) accNumInput.value = btn.getAttribute('data-account-number') || '';
      if (isActiveInput) isActiveInput.checked = btn.getAttribute('data-is-active') === '1';
      if (isPrimaryInput) isPrimaryInput.checked = btn.getAttribute('data-is-primary') === '1';
      editBankModal.show();
    });
  }

  // Modal nonaktifkan rekening bank
  const deactivateBankModalEl = document.getElementById('pbsDeactivateBankModal');
  if (deactivateBankModalEl && typeof bootstrap !== 'undefined') {
    const deactivateBankModal = new bootstrap.Modal(deactivateBankModalEl);
    const deactivateBankForm = document.getElementById('pbsDeactivateBankForm');
    const deactivateBankLabel = document.getElementById('pbsDeactivateBankLabel');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-deactivate-bank');
      if (!btn) return;
      if (deactivateBankForm) deactivateBankForm.action = btn.getAttribute('data-action-url') || '';
      if (deactivateBankLabel) deactivateBankLabel.textContent = btn.getAttribute('data-bank-label') || '-';
      deactivateBankModal.show();
    });
  }

  // DataTables Phase 4: Master Komponen, Ringkasan Karyawan, Detail Komponen Karyawan
  ['#pbsComponentsTable', '#pbsEmpSalarySummaryTable', '#pbsEmpComponentsDetailTable'].forEach(function (selector) {
    const tbl = document.querySelector(selector);
    if (tbl && typeof window.jQuery !== 'undefined' && typeof window.jQuery.fn.DataTable !== 'undefined') {
      window.jQuery(tbl).DataTable({
        pageLength: 15,
        lengthMenu: [10, 15, 25, 50, 100],
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ data',
          info: 'Menampilkan _START_ s.d. _END_ dari _TOTAL_ data',
          infoEmpty: 'Tidak ada data tersedia',
          zeroRecords: 'Tidak ada data yang cocok',
          paginate: {
            first: 'Awal',
            last: 'Akhir',
            next: 'Berikutnya',
            previous: 'Sebelumnya'
          }
        }
      });
    }
  });

  // Sinkronisasi kategori <-> kelompok pada modal tambah komponen
  const addCompCat = document.getElementById('add_comp_category');
  const addCompGrp = document.getElementById('add_comp_group');
  if (addCompCat && addCompGrp) {
    addCompCat.addEventListener('change', function () {
      if (addCompCat.value === 'DEDUCTION') {
        addCompGrp.value = 'DEDUCTION';
      } else if (addCompGrp.value === 'DEDUCTION') {
        addCompGrp.value = 'FIXED_EARNING';
      }
    });
  }

  // Modal Edit Komponen Gaji (Modul A)
  const editCompModalEl = document.getElementById('pbsEditComponentModal');
  if (editCompModalEl && typeof bootstrap !== 'undefined') {
    const editCompModal = new bootstrap.Modal(editCompModalEl);
    const editForm = document.getElementById('pbsEditComponentForm');
    const sysNotice = document.getElementById('edit_comp_system_notice');
    const codeEl = document.getElementById('edit_comp_code');
    const nameEl = document.getElementById('edit_comp_name');
    const catEl = document.getElementById('edit_comp_category');
    const grpEl = document.getElementById('edit_comp_group');
    const methodEl = document.getElementById('edit_comp_method');
    const sortEl = document.getElementById('edit_comp_sort');
    const descEl = document.getElementById('edit_comp_description');
    const notesEl = document.getElementById('edit_comp_notes');
    const activeEl = document.getElementById('edit_comp_active');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-edit-component');
      if (!btn) return;
      const isSys = btn.getAttribute('data-is-system') === '1';
      if (editForm) editForm.action = btn.getAttribute('data-action-url') || '';
      if (codeEl) {
        codeEl.value = btn.getAttribute('data-code') || '';
        codeEl.readOnly = isSys;
      }
      if (nameEl) nameEl.value = btn.getAttribute('data-name') || '';
      if (catEl) {
        catEl.value = btn.getAttribute('data-category') || 'EARNING';
        catEl.disabled = isSys;
      }
      if (grpEl) grpEl.value = btn.getAttribute('data-group') || 'FIXED_EARNING';
      if (methodEl) methodEl.value = btn.getAttribute('data-method') || 'FIXED';
      if (sortEl) sortEl.value = btn.getAttribute('data-sort') || '100';
      if (descEl) descEl.value = btn.getAttribute('data-description') || '';
      if (notesEl) notesEl.value = btn.getAttribute('data-notes') || '';
      if (activeEl) {
        activeEl.checked = btn.getAttribute('data-is-active') === '1';
        activeEl.disabled = isSys;
      }
      if (sysNotice) sysNotice.classList.toggle('d-none', !isSys);
      editCompModal.show();
    });
  }

  // Modal Toggle Status Komponen (Modul A)
  const toggleCompModalEl = document.getElementById('pbsToggleComponentModal');
  if (toggleCompModalEl && typeof bootstrap !== 'undefined') {
    const toggleCompModal = new bootstrap.Modal(toggleCompModalEl);
    const toggleForm = document.getElementById('pbsToggleComponentForm');
    const toggleTarget = document.getElementById('toggle_comp_target_active');
    const toggleLabel = document.getElementById('toggle_comp_action_label');
    const toggleName = document.getElementById('toggle_comp_name');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-toggle-component');
      if (!btn) return;
      const targetActive = btn.getAttribute('data-target-active') || '0';
      if (toggleForm) toggleForm.action = btn.getAttribute('data-action-url') || '';
      if (toggleTarget) toggleTarget.value = targetActive;
      if (toggleLabel) toggleLabel.textContent = targetActive === '1' ? 'mengaktifkan' : 'menonaktifkan';
      if (toggleName) toggleName.textContent = btn.getAttribute('data-name') || '-';
      toggleCompModal.show();
    });
  }

  // Modal Ubah Nominal (Versi Baru) Komponen Karyawan (Modul B)
  const updEmpCompModalEl = document.getElementById('pbsUpdateVersionEmpCompModal');
  if (updEmpCompModalEl && typeof bootstrap !== 'undefined') {
    const updEmpCompModal = new bootstrap.Modal(updEmpCompModalEl);
    const updForm = document.getElementById('pbsUpdateVersionEmpCompForm');
    const updName = document.getElementById('upd_emp_comp_name');
    const updOldAmount = document.getElementById('upd_emp_comp_old_amount');
    const updOldFrom = document.getElementById('upd_emp_comp_old_from');
    const updNewAmount = document.getElementById('upd_emp_comp_new_amount');
    const updNewFrom = document.getElementById('upd_emp_comp_new_from');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-update-emp-comp');
      if (!btn) return;
      const oldAmt = parseFloat(btn.getAttribute('data-old-amount') || '0');
      const oldFrom = btn.getAttribute('data-old-from') || '';
      if (updForm) updForm.action = btn.getAttribute('data-action-url') || '';
      if (updName) updName.textContent = btn.getAttribute('data-comp-name') || '-';
      if (updOldAmount) updOldAmount.textContent = 'Rp ' + oldAmt.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      if (updOldFrom) updOldFrom.textContent = oldFrom;
      if (updNewAmount) updNewAmount.value = btn.getAttribute('data-old-amount') || '0';
      if (updNewFrom) {
        const today = new Date().toISOString().slice(0, 10);
        updNewFrom.value = today > oldFrom ? today : '';
      }
      updEmpCompModal.show();
    });
  }

  // Modal Nonaktifkan Komponen Karyawan (Modul B)
  const deactEmpCompModalEl = document.getElementById('pbsDeactivateEmpCompModal');
  if (deactEmpCompModalEl && typeof bootstrap !== 'undefined') {
    const deactEmpCompModal = new bootstrap.Modal(deactEmpCompModalEl);
    const deactForm = document.getElementById('pbsDeactivateEmpCompForm');
    const deactName = document.getElementById('deact_emp_comp_name');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-deactivate-emp-comp');
      if (!btn) return;
      if (deactForm) deactForm.action = btn.getAttribute('data-action-url') || '';
      if (deactName) deactName.textContent = btn.getAttribute('data-comp-name') || '-';
      deactEmpCompModal.show();
    });
  }

  // DataTables Phase 5 (Periode, Absensi, Keterlambatan, Absen, Lembur, SPD, Kasbon)
  document.querySelectorAll('.pbs-datatable').forEach(function (tbl) {
    if (typeof window.jQuery !== 'undefined' && typeof window.jQuery.fn.DataTable !== 'undefined') {
      window.jQuery(tbl).DataTable({
        pageLength: 15,
        lengthMenu: [10, 15, 25, 50, 100],
        order: [],
        language: {
          search: 'Cari:',
          lengthMenu: 'Tampilkan _MENU_ data',
          info: 'Menampilkan _START_ s.d. _END_ dari _TOTAL_ data',
          infoEmpty: 'Tidak ada data tersedia',
          zeroRecords: 'Tidak ada data yang cocok',
          paginate: {
            first: 'Awal',
            last: 'Akhir',
            next: 'Berikutnya',
            previous: 'Sebelumnya'
          }
        }
      });
    }
  });

  // Phase 5: Modal Edit / Close / Reopen Periode Kerja
  const editPeriodModalEl = document.getElementById('pbsEditPeriodModal');
  if (editPeriodModalEl && typeof bootstrap !== 'undefined') {
    const editPeriodModal = new bootstrap.Modal(editPeriodModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-edit-period');
      if (!btn) return;
      document.getElementById('pbsEditPeriodForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('edit_period_label').textContent = btn.getAttribute('data-label') || '-';
      document.getElementById('edit_period_start').value = btn.getAttribute('data-start-date') || '';
      document.getElementById('edit_period_end').value = btn.getAttribute('data-end-date') || '';
      document.getElementById('edit_period_days').value = btn.getAttribute('data-working-days') || '26';
      document.getElementById('edit_period_cutoff').value = btn.getAttribute('data-cutoff-date') || '';
      document.getElementById('edit_period_notes').value = btn.getAttribute('data-notes') || '';
      editPeriodModal.show();
    });
  }

  const closePeriodModalEl = document.getElementById('pbsClosePeriodModal');
  if (closePeriodModalEl && typeof bootstrap !== 'undefined') {
    const closePeriodModal = new bootstrap.Modal(closePeriodModalEl);
    document.addEventListener('click', function (e) {
      const btnClose = e.target.closest('.btn-close-period');
      const btnReopen = e.target.closest('.btn-reopen-period');
      const btn = btnClose || btnReopen;
      if (!btn) return;
      document.getElementById('pbsClosePeriodForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('close_period_label').textContent = btn.getAttribute('data-label') || '-';
      const titleEl = document.getElementById('close_period_title');
      const submitBtn = document.getElementById('close_period_submit_btn');
      if (btnReopen) {
        if (titleEl) titleEl.textContent = 'Buka Kembali Periode Kerja (Direktur)';
        if (submitBtn) {
          submitBtn.textContent = 'Buka Kembali (OPEN)';
          submitBtn.className = 'btn btn-warning';
        }
      } else {
        if (titleEl) titleEl.textContent = 'Tutup Periode Kerja (CLOSED)';
        if (submitBtn) {
          submitBtn.textContent = 'Tutup & Kunci Periode';
          submitBtn.className = 'btn btn-danger';
        }
      }
      closePeriodModal.show();
    });
  }

  // Phase 5: Modal Koreksi Absensi
  const corrAttModalEl = document.getElementById('pbsCorrectAttendanceModal');
  if (corrAttModalEl && typeof bootstrap !== 'undefined') {
    const corrAttModal = new bootstrap.Modal(corrAttModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-correct-attendance');
      if (!btn) return;
      document.getElementById('pbsCorrectAttendanceForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('corr_att_emp_name').textContent = btn.getAttribute('data-emp-name') || '-';
      document.getElementById('corr_att_shift').value = btn.getAttribute('data-shift') || 'REGULER';
      document.getElementById('corr_att_status').value = btn.getAttribute('data-status') || 'HADIR';
      document.getElementById('corr_att_in').value = btn.getAttribute('data-in') || '';
      document.getElementById('corr_att_out').value = btn.getAttribute('data-out') || '';
      document.getElementById('corr_att_late').value = btn.getAttribute('data-late') || '0';
      document.getElementById('corr_att_unpaid').checked = btn.getAttribute('data-unpaid') === '1';
      document.getElementById('corr_att_notes').value = btn.getAttribute('data-notes') || '';
      corrAttModal.show();
    });
  }

  // Phase 5: Modal Koreksi Keterlambatan & Ketidakhadiran
  const corrLateModalEl = document.getElementById('pbsCorrectLateModal');
  if (corrLateModalEl && typeof bootstrap !== 'undefined') {
    const corrLateModal = new bootstrap.Modal(corrLateModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-correct-late');
      if (!btn) return;
      document.getElementById('pbsCorrectLateForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('corr_late_label').textContent = btn.getAttribute('data-label') || '-';
      document.getElementById('corr_late_minutes').value = btn.getAttribute('data-minutes') || '1';
      document.getElementById('corr_late_notes').value = btn.getAttribute('data-notes') || '';
      corrLateModal.show();
    });
  }

  const corrAbsModalEl = document.getElementById('pbsCorrectAbsenceModal');
  if (corrAbsModalEl && typeof bootstrap !== 'undefined') {
    const corrAbsModal = new bootstrap.Modal(corrAbsModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-correct-absence');
      if (!btn) return;
      document.getElementById('pbsCorrectAbsenceForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('corr_abs_label').textContent = btn.getAttribute('data-label') || '-';
      document.getElementById('corr_abs_type').value = btn.getAttribute('data-type') || 'ALPHA';
      document.getElementById('corr_abs_days').value = btn.getAttribute('data-days') || '1.0';
      document.getElementById('corr_abs_reason_note').value = btn.getAttribute('data-reason-note') || '';
      corrAbsModal.show();
    });
  }

  // Phase 5: Modal Koreksi Lembur
  const corrOtModalEl = document.getElementById('pbsCorrectOvertimeModal');
  if (corrOtModalEl && typeof bootstrap !== 'undefined') {
    const corrOtModal = new bootstrap.Modal(corrOtModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-correct-overtime');
      if (!btn) return;
      document.getElementById('pbsCorrectOvertimeForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('corr_ot_label').textContent = btn.getAttribute('data-label') || '-';
      document.getElementById('corr_ot_start').value = btn.getAttribute('data-start') || '17:00';
      document.getElementById('corr_ot_end').value = btn.getAttribute('data-end') || '19:00';
      document.getElementById('corr_ot_overnight').checked = btn.getAttribute('data-overnight') === '1';
      document.getElementById('corr_ot_desc').value = btn.getAttribute('data-desc') || '';
      corrOtModal.show();
    });
  }

  // Phase 5: Modal Penolakan Generik
  const rejectGenericModalEl = document.getElementById('pbsRejectGenericModal');
  if (rejectGenericModalEl && typeof bootstrap !== 'undefined') {
    const rejectModal = new bootstrap.Modal(rejectGenericModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-reject-generic');
      if (!btn) return;
      document.getElementById('pbsRejectGenericForm').action = btn.getAttribute('data-action-url') || '';
      document.getElementById('reject_generic_target_status').value = btn.getAttribute('data-target-status') || 'REJECTED';
      document.getElementById('reject_generic_label').textContent = btn.getAttribute('data-label') || '-';
      rejectModal.show();
    });
  }

  // Phase 5: SPD Kategori ADVANCE memaksa saluran SEPARATE & Kalkulator Selisih LPJ
  const spdCatEl = document.getElementById('spd_create_category');
  const spdChanEl = document.getElementById('spd_create_channel');
  if (spdCatEl && spdChanEl) {
    spdCatEl.addEventListener('change', function () {
      if (spdCatEl.value === 'ADVANCE') {
        spdChanEl.value = 'SEPARATE';
        spdChanEl.disabled = true;
      } else {
        spdChanEl.disabled = false;
      }
    });
    const spdForm = spdCatEl.closest('form');
    if (spdForm) {
      spdForm.addEventListener('submit', function () {
        spdChanEl.disabled = false;
      });
    }
  }

  const spdAdvRef = document.getElementById('spd_adv_amount_ref');
  const spdRealizedIn = document.getElementById('spd_realized_input');
  const spdVarPreview = document.getElementById('spd_variance_preview');
  if (spdAdvRef && spdRealizedIn && spdVarPreview) {
    spdRealizedIn.addEventListener('input', function () {
      const adv = parseFloat(spdAdvRef.getAttribute('data-amount') || '0');
      const real = parseFloat(spdRealizedIn.value || '0');
      if (isNaN(real) || real < 0) return;
      const diff = real - adv;
      if (Math.abs(diff) < 1) {
        spdVarPreview.innerHTML = '<span class="text-success fw-semibold">EVEN (Impas):</span> Realisasi sama dengan uang muka.';
      } else if (diff < 0) {
        spdVarPreview.innerHTML = '<span class="text-danger fw-semibold">SPD_GANTUNGAN (Kurang Pakai):</span> Sisa Rp ' + Math.abs(diff).toLocaleString('id-ID') + ' wajib dikembalikan/dipotong.';
      } else {
        spdVarPreview.innerHTML = '<span class="text-primary fw-semibold">SPD_REIMBURSE (Lebih Pakai):</span> Perusahaan mengganti selisih Rp ' + diff.toLocaleString('id-ID') + '.';
      }
    });
  }

  // Phase 5: SPD Reverse Payment Modal
  const revSpdPayModalEl = document.getElementById('pbsSpdReversePayModal');
  if (revSpdPayModalEl && typeof bootstrap !== 'undefined') {
    const revModal = new bootstrap.Modal(revSpdPayModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-reverse-spd-pay');
      if (!btn) return;
      document.getElementById('rev_spd_payment_id').value = btn.getAttribute('data-payment-id') || '';
      document.getElementById('rev_spd_payment_ref').textContent = btn.getAttribute('data-payment-ref') || '';
      revModal.show();
    });
  }

  // Phase 5: Kasbon Modal Atur Plafon & Preview Cicilan
  const editLimitModalEl = document.getElementById('pbsEditLoanLimitModal');
  if (editLimitModalEl && typeof bootstrap !== 'undefined') {
    const editLimitModal = new bootstrap.Modal(editLimitModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-edit-loan-limit');
      if (!btn) return;
      document.getElementById('limit_emp_id').value = btn.getAttribute('data-emp-id') || '';
      document.getElementById('limit_emp_name').textContent = btn.getAttribute('data-emp-name') || '';
      document.getElementById('limit_amount_input').value = btn.getAttribute('data-current-limit') || '0';
      editLimitModal.show();
    });
  }

  const loanPrincipalEl = document.getElementById('loan_principal_input');
  const loanTenorEl = document.getElementById('loan_tenor_input');
  const loanSchemeEl = document.getElementById('loan_scheme_select');
  const loanPreviewEl = document.getElementById('loan_installment_preview');
  function updateLoanPreview() {
    if (!loanPrincipalEl || !loanTenorEl || !loanSchemeEl || !loanPreviewEl) return;
    const p = parseFloat(loanPrincipalEl.value || '0');
    const t = parseInt(loanTenorEl.value || '1', 10);
    if (p <= 0 || t <= 0) {
      loanPreviewEl.textContent = 'Masukkan nominal pokok dan tenor untuk melihat estimasi cicilan.';
      return;
    }
    if (loanSchemeEl.value === 'FIXED_AMOUNT') {
      const perMonth = Math.round(p / t);
      loanPreviewEl.innerHTML = 'Estimasi cicilan tetap: <strong>Rp ' + perMonth.toLocaleString('id-ID') + ' / bulan</strong> selama ' + t + ' bulan.';
    } else if (loanSchemeEl.value === 'PERCENTAGE_SALARY') {
      loanPreviewEl.textContent = 'Cicilan bulanan akan dihitung otomatis berdasarkan persentase dari gaji tetap karyawan saat kasbon disetujui.';
    } else {
      loanPreviewEl.textContent = 'Jadwal cicilan manual per bulan dapat ditentukan secara spesifik ketika melakukan persetujuan (APPROVE).';
    }
  }
  if (loanPrincipalEl && loanTenorEl && loanSchemeEl) {
    loanPrincipalEl.addEventListener('input', updateLoanPreview);
    loanTenorEl.addEventListener('input', updateLoanPreview);
    loanSchemeEl.addEventListener('change', updateLoanPreview);
  }

  // Phase 6: Perlindungan Double Submission + Loading State pada Form Konfirmasi
  document.querySelectorAll('form.pbs-confirm-submit-form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.dataset.submitting === '1') {
        e.preventDefault();
        return;
      }
      if (!form.checkValidity()) {
        return;
      }
      form.dataset.submitting = '1';
      const submitBtn = form.querySelector('.pbs-submit-btn') || form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.dataset.originalHtml = submitBtn.innerHTML;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Memproses...';
      }
    });
  });

  // Phase 6: Modal Ringkasan Cepat Detail Payroll Karyawan
  const pqModalEl = document.getElementById('pbsPayrollQuickDetailModal');
  if (pqModalEl && typeof bootstrap !== 'undefined') {
    const pqModal = new bootstrap.Modal(pqModalEl);
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-payroll-quick-detail');
      if (!btn) return;
      let d = {};
      try {
        d = JSON.parse(btn.getAttribute('data-detail') || '{}');
      } catch (err) {
        d = {};
      }
      document.getElementById('pq_emp_name').textContent = d.full_name || '-';
      document.getElementById('pq_nik_pos').textContent = (d.nik || '-') + ' / ' + (d.position || '-') + ' (' + (d.employment_status || '-') + ')';
      document.getElementById('pq_span').textContent = (d.active_span || '-') + ' (rasio: ' + (d.prorate_ratio || '1') + ')';
      document.getElementById('pq_work_mins').textContent = d.effective_work_minutes || '-';
      document.getElementById('pq_bank').textContent = d.bank || '-';
      document.getElementById('pq_ot').textContent = d.overtime_minutes || '0 menit';
      document.getElementById('pq_late_abs').textContent = (d.late_minutes || '0 menit') + ' / ' + (d.absent_days || '0 hari');
      document.getElementById('pq_pph21').textContent = d.pph21_note || 'Nonaktif';
      document.getElementById('pq_non_transfer').textContent = (d.employer_bpjs || 'Rp 0') + ' / SPD: ' + (d.separate_spd || 'Rp 0');
      document.getElementById('pq_gross').textContent = d.gross_income || 'Rp 0';
      document.getElementById('pq_ded').textContent = d.total_deductions || 'Rp 0';
      document.getElementById('pq_net').textContent = d.net_pay || 'Rp 0';
      document.getElementById('pq_full_detail_link').href = d.detail_url || '#';

      const warnBox = document.getElementById('pq_warnings_box');
      const warns = Array.isArray(d.warnings) ? d.warnings : [];
      if (warnBox) {
        if (warns.length > 0) {
          warnBox.classList.remove('d-none');
          warnBox.textContent = '';
          const title = document.createElement('strong');
          title.textContent = 'Catatan Validasi: ';
          warnBox.appendChild(title);
          warnBox.appendChild(document.createTextNode(warns.join(' | ')));
        } else {
          warnBox.classList.add('d-none');
          warnBox.textContent = '';
        }
      }
      pqModal.show();
    });
  }

  // Phase 6: Modal Catat Transfer Gaji Tunggal
  const recPayModalEl = document.getElementById('pbsRecordSinglePaymentModal');
  if (recPayModalEl && typeof bootstrap !== 'undefined') {
    const recPayModal = new bootstrap.Modal(recPayModalEl);
    const recForm = document.getElementById('pbsRecordSinglePaymentForm');
    const recPayrollId = document.getElementById('rec_pay_payroll_id');
    const recEmpName = document.getElementById('rec_pay_emp_name');
    const recNetPay = document.getElementById('rec_pay_net_pay');
    const recBankSelect = document.getElementById('rec_pay_bank_select');
    const recVerified = document.getElementById('rec_pay_verified');

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-record-payroll-payment');
      if (!btn) return;
      if (recForm) {
        recForm.action = btn.getAttribute('data-action-url') || '';
        recForm.dataset.submitting = '0';
        const sb = recForm.querySelector('.pbs-submit-btn');
        if (sb && sb.dataset.originalHtml) {
          sb.disabled = false;
          sb.innerHTML = sb.dataset.originalHtml;
        }
      }
      if (recPayrollId) recPayrollId.value = btn.getAttribute('data-payroll-id') || '';
      if (recEmpName) recEmpName.textContent = btn.getAttribute('data-emp-name') || '-';
      if (recNetPay) recNetPay.textContent = btn.getAttribute('data-net-pay') || '-';
      if (recVerified) recVerified.checked = false;

      if (recBankSelect) {
        recBankSelect.innerHTML = '';
        let banks = [];
        try {
          banks = JSON.parse(btn.getAttribute('data-banks') || '[]');
        } catch (err) {
          banks = [];
        }
        banks.forEach(function (b) {
          const opt = document.createElement('option');
          opt.value = b.id;
          opt.textContent = b.label;
          recBankSelect.appendChild(opt);
        });
      }
      recPayModal.show();
    });
  }

  // Phase 6: Modal Reversal Pembayaran Gaji
  const revPayModalEl = document.getElementById('pbsReversePayrollPaymentModal');
  if (revPayModalEl && typeof bootstrap !== 'undefined') {
    const revPayModal = new bootstrap.Modal(revPayModalEl);
    const revForm = document.getElementById('pbsReversePayrollPaymentForm');
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.btn-reverse-payroll-payment');
      if (!btn) return;
      if (revForm) {
        revForm.action = btn.getAttribute('data-action-url') || '';
        revForm.dataset.submitting = '0';
        const sb = revForm.querySelector('.pbs-submit-btn');
        if (sb && sb.dataset.originalHtml) {
          sb.disabled = false;
          sb.innerHTML = sb.dataset.originalHtml;
        }
      }
      document.getElementById('rev_pay_batch_id').value = btn.getAttribute('data-batch-id') || '';
      document.getElementById('rev_pay_emp_name').textContent = btn.getAttribute('data-emp-name') || '-';
      document.getElementById('rev_pay_ref').textContent = btn.getAttribute('data-payment-ref') || '-';
      document.getElementById('rev_pay_amount').textContent = btn.getAttribute('data-amount') || '-';
      revPayModal.show();
    });
  }
});
