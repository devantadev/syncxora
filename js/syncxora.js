(function () {
  'use strict';

  function pluginUrl(path) {
    var root = (typeof CFG_GLPI !== 'undefined' && CFG_GLPI.root_doc) ? CFG_GLPI.root_doc : '';
    return root + '/plugins/syncxora/' + path.replace(/^\//, '');
  }

  function csrfToken() {
    if (typeof getAjaxCsrfToken === 'function') {
      return getAjaxCsrfToken();
    }
    var meta = document.querySelector('meta[property="glpi:csrf_token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function postJson(url, body) {
    return fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: {
        'X-Glpi-Csrf-Token': csrfToken() || ''
      }
    }).then(function (response) {
      return response.text().then(function (text) {
        try {
          return JSON.parse(text);
        } catch (e) {
          throw new Error('Invalid server response (HTTP ' + response.status + ')');
        }
      });
    });
  }

  function defaultPorts() {
    return window.SYNCXORA_DEFAULT_PORTS || { mysql: 3306, pgsql: 5432, sqlsrv: 1433 };
  }

  function findConnectionForm(fromEl) {
    return fromEl
      ? fromEl.closest('form')
      : document.querySelector('form[name="asset_form"], form[name="form"], form.main_form');
  }

  function fieldValue(form, name, fallbackId) {
    if (!form) {
      return '';
    }
    var el = form.querySelector('[name="' + name + '"]');
    if (!el && fallbackId) {
      el = document.getElementById(fallbackId);
    }
    return el ? String(el.value || '').trim() : '';
  }

  window.syncxoraOnDriverChange = function (selectEl) {
    var ports = defaultPorts();
    var driver = selectEl ? String(selectEl.value || '') : '';
    var port = ports[driver];
    if (!port) {
      return;
    }
    var form = findConnectionForm(selectEl);
    var portEl = form
      ? (form.querySelector('#syncxora-port') || form.querySelector('[name="port"]'))
      : document.getElementById('syncxora-port');
    if (portEl) {
      portEl.value = port;
    }
  };

  function collectColumnTypes(container) {
    var types = {};
    container.querySelectorAll('.syncxora-col-type').forEach(function (el) {
      types[el.getAttribute('data-col')] = el.value;
    });
    return types;
  }

  document.addEventListener('change', function (ev) {
    var target = ev.target;
    if (!target || target.name !== 'driver') {
      return;
    }
    if (!target.closest || !target.closest('form')) {
      return;
    }
    window.syncxoraOnDriverChange(target);
  });

  document.addEventListener('click', function (ev) {
    var testBtn = ev.target.closest('#syncxora-test-connection');
    if (testBtn) {
      ev.preventDefault();
      var result = document.getElementById('syncxora-test-result');
      if (result) {
        result.textContent = '...';
        result.className = '';
      }

      var form = findConnectionForm(testBtn);
      var body = new FormData();
      body.append('id', testBtn.getAttribute('data-id') || '0');
      body.append('driver', fieldValue(form, 'driver'));
      body.append('host', fieldValue(form, 'host', 'syncxora-host'));
      body.append('port', fieldValue(form, 'port', 'syncxora-port'));
      body.append('database_name', fieldValue(form, 'database_name', 'syncxora-database-name'));
      body.append('user', fieldValue(form, 'user', 'syncxora-user'));
      body.append('password', fieldValue(form, 'password', 'syncxora-password'));

      postJson(pluginUrl('ajax/test_connection.php'), body).then(function (data) {
        if (!result) {
          return;
        }
        result.textContent = data.message || '';
        result.className = data.ok ? 'ok' : 'err';
      }).catch(function (err) {
        if (result) {
          result.textContent = String(err.message || err);
          result.className = 'err';
        }
      });
      return;
    }

    var runBtn = ev.target.closest('#syncxora-run-query');
    if (runBtn) {
      ev.preventDefault();
      var preview = document.getElementById('syncxora-query-preview');
      var sql = document.getElementById('syncxora-sql-query');
      var form = findConnectionForm(runBtn);
      var fd = new FormData();
      fd.append('id', runBtn.getAttribute('data-id') || '0');
      if (sql) {
        fd.append('sql_query', sql.value);
      }
      fd.append(
        'plugin_syncxora_connections_id',
        fieldValue(form, 'plugin_syncxora_connections_id')
      );
      if (preview) {
        preview.innerHTML = '<div class="text-muted">...</div>';
      }
      postJson(pluginUrl('ajax/run_query.php'), fd).then(function (data) {
        if (!preview) {
          return;
        }
        if (!data.ok) {
          preview.innerHTML = '<div class="alert alert-danger">' + (data.message || 'Error') + '</div>';
          return;
        }
        preview.innerHTML = '<div class="syncxora-preview-wrap">' + data.html + '</div>';
      }).catch(function (err) {
        if (preview) {
          preview.innerHTML = '<div class="alert alert-danger">' + String(err.message || err) + '</div>';
        }
      });
      return;
    }

    var saveTypes = ev.target.closest('#syncxora-save-types');
    if (saveTypes) {
      ev.preventDefault();
      var box = document.getElementById('syncxora-query-preview');
      var sqlEl = document.getElementById('syncxora-sql-query');
      var formData = new FormData();
      formData.append('id', saveTypes.getAttribute('data-id'));
      formData.append('save_types', '1');
      if (sqlEl) {
        formData.append('sql_query', sqlEl.value);
      }
      if (box) {
        var types = collectColumnTypes(box);
        Object.keys(types).forEach(function (k) {
          formData.append('column_types[' + k + ']', types[k]);
        });
      }
      postJson(pluginUrl('ajax/run_query.php'), formData).then(function (data) {
        window.alert(data.ok ? 'OK' : (data.message || 'Error'));
      }).catch(function (err) {
        window.alert(String(err.message || err));
      });
    }
  });

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function fillSelect(selectEl, options, selected) {
    if (!selectEl) {
      return;
    }
    var html = '<option value="">-----</option>';
    Object.keys(options || {}).forEach(function (key) {
      var sel = String(selected) === String(key) ? ' selected' : '';
      html += '<option value="' + escapeHtml(key) + '"' + sel + '>'
        + escapeHtml(options[key]) + '</option>';
    });
    selectEl.innerHTML = html;
  }

  function guessTarget(sourceName, targetFields) {
    var lower = String(sourceName || '').toLowerCase();
    var keys = Object.keys(targetFields || {});
    for (var i = 0; i < keys.length; i++) {
      if (keys[i].toLowerCase() === lower) {
        return keys[i];
      }
    }
    var aliases = {
      idusuario: 'name',
      usuario: 'name',
      login: 'name',
      user: 'name',
      username: 'name',
      acceso: 'name',
      correo: '_useremails',
      email: '_useremails',
      mail: '_useremails',
      nombre: 'firstname',
      nombres: 'firstname',
      firstname: 'firstname',
      apellido: 'realname',
      apellidopaterno: 'realname',
      apellidomaterno: 'realname',
      realname: 'realname',
      documentoidentidad: 'registration_number',
      telefono: 'phone',
      phone: 'phone',
      mobile: 'mobile',
      celular: 'mobile'
    };
    if (aliases[lower] && targetFields[aliases[lower]]) {
      return aliases[lower];
    }
    return '';
  }

  function findExisting(existing, name) {
    if (!existing || !name) {
      return {};
    }
    if (existing[name]) {
      return existing[name];
    }
    var lower = String(name).toLowerCase();
    var keys = Object.keys(existing);
    for (var i = 0; i < keys.length; i++) {
      if (String(keys[i]).toLowerCase() === lower) {
        return existing[keys[i]];
      }
    }
    return {};
  }

  function findSelectedKey(options, selected) {
    if (!selected) {
      return '';
    }
    if (Object.prototype.hasOwnProperty.call(options || {}, selected)) {
      return selected;
    }
    var lower = String(selected).toLowerCase();
    var keys = Object.keys(options || {});
    for (var i = 0; i < keys.length; i++) {
      if (String(keys[i]).toLowerCase() === lower) {
        return keys[i];
      }
    }
    return selected;
  }

  function captureCurrentMapping() {
    var captured = {};
    document.querySelectorAll('#syncxora-mapping-body tr').forEach(function (tr) {
      var src = tr.querySelector('input[name*="[source_field]"]');
      var tgt = tr.querySelector('select[name*="[target_field]"]');
      var typ = tr.querySelector('select[name*="[source_type]"]');
      if (!src || !src.value) {
        return;
      }
      var row = {
        source_field: src.value,
        target_field: tgt ? String(tgt.value || '') : '',
        source_type: typ ? String(typ.value || 'string') : 'string'
      };
      captured[src.value] = row;
      captured[String(src.value).toLowerCase()] = row;
    });
    return captured;
  }

  function mappingBodyHasRows() {
    return !!document.querySelector('#syncxora-mapping-body input[name*="[source_field]"]');
  }

  function updatePreviewOnly(data) {
    var preview = document.getElementById('syncxora-mapping-preview');
    if (!preview) {
      return;
    }
    var cols = data.columns || [];
    var rows = data.rows || [];
    if (cols.length === 0) {
      return;
    }
    var table = '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr>';
    cols.forEach(function (c) {
      table += '<th>' + escapeHtml(c.name) + '</th>';
    });
    table += '</tr></thead><tbody>';
    rows.forEach(function (row) {
      table += '<tr>';
      cols.forEach(function (c) {
        var val = row[c.name];
        if (val === null || typeof val === 'undefined') {
          var lower = String(c.name).toLowerCase();
          var foundKey = Object.keys(row).find(function (k) {
            return String(k).toLowerCase() === lower;
          });
          val = foundKey ? row[foundKey] : '';
        }
        table += '<td>' + escapeHtml(val) + '</td>';
      });
      table += '</tr>';
    });
    table += '</tbody></table></div>';
    table += '<p class="text-muted">' + rows.length + ' row(s) preview</p>';
    preview.innerHTML = table;
  }

  function refreshDedupeOptions(data) {
    var boot = window.SYNCXORA_MAPPING_BOOTSTRAP || {};
    var sourceFields = data.source_fields || boot.source_fields || {};
    var targetFields = data.target_fields || boot.target_fields || {};
    var sourceSelect = document.getElementById('syncxora-dedupe-source');
    var targetSelect = document.getElementById('syncxora-dedupe-target');
    var currentSource = sourceSelect ? sourceSelect.value : (boot.dedupe_field || '');
    var currentTarget = targetSelect ? targetSelect.value : (boot.dedupe_target_field || '');
    fillSelect(sourceSelect, sourceFields, findSelectedKey(sourceFields, currentSource));
    fillSelect(targetSelect, targetFields, findSelectedKey(targetFields, currentTarget));
  }

  function renderMappingUI(data) {
    var boot = window.SYNCXORA_MAPPING_BOOTSTRAP || {};
    var types = boot.types || {
      string: 'string', int: 'int', decimal: 'decimal',
      date: 'date', datetime: 'datetime', boolean: 'boolean'
    };
    var existing = {};
    (boot.existing_mapping || []).forEach(function (row) {
      if (row && row.source_field) {
        existing[row.source_field] = row;
        existing[String(row.source_field).toLowerCase()] = row;
      }
    });
    var captured = captureCurrentMapping();
    Object.keys(captured).forEach(function (key) {
      existing[key] = captured[key];
    });

    var sourceFields = data.source_fields || boot.source_fields || {};
    var targetFields = data.target_fields || boot.target_fields || {};

    refreshDedupeOptions(data);

    var body = document.getElementById('syncxora-mapping-body');
    if (body) {
      var columns = data.columns || [];
      if (columns.length === 0 && boot.existing_mapping && boot.existing_mapping.length) {
        columns = boot.existing_mapping.map(function (row) {
          return { name: row.source_field, type: row.source_type || 'string' };
        });
      }
      if (columns.length === 0) {
        body.innerHTML = '<tr><td colspan="3" class="text-muted">No columns</td></tr>';
      } else {
        var html = '';
        columns.forEach(function (col, i) {
          var name = col.name;
          var prev = findExisting(existing, name);
          var selectedType = prev.source_type || col.type || 'string';
          var selectedTarget = prev.target_field || '';
          if (!selectedTarget) {
            selectedTarget = guessTarget(name, targetFields);
          }
          html += '<tr>';
          html += '<td><input type="hidden" name="field_mapping[' + i + '][source_field]" value="'
            + escapeHtml(name) + '"><code>' + escapeHtml(name) + '</code></td>';
          html += '<td><select class="form-select form-select-sm" name="field_mapping[' + i + '][source_type]">';
          Object.keys(types).forEach(function (t) {
            html += '<option value="' + t + '"' + (selectedType === t ? ' selected' : '') + '>' + t + '</option>';
          });
          html += '</select></td>';
          html += '<td><select class="form-select form-select-sm" name="field_mapping[' + i + '][target_field]">';
          html += '<option value="">-----</option>';
          Object.keys(targetFields).forEach(function (tf) {
            html += '<option value="' + escapeHtml(tf) + '"'
              + (selectedTarget === tf ? ' selected' : '') + '>'
              + escapeHtml(targetFields[tf]) + '</option>';
          });
          html += '</select></td>';
          html += '</tr>';
        });
        body.innerHTML = html;
      }
    }

    updatePreviewOnly(data);
  }

  window.syncxoraLoadMappingMeta = function (options) {
    var opts = options || {};
    var forceRemap = !!opts.forceRemap;
    var form = document.querySelector('form[name="asset_form"], form[name="form"], form.main_form')
      || document.querySelector('form');
    var preview = document.getElementById('syncxora-mapping-preview');
    var boot = window.SYNCXORA_MAPPING_BOOTSTRAP || {};
    var queryId = fieldValue(form, 'plugin_syncxora_queries_id');
    var itemtype = fieldValue(form, 'target_itemtype') || 'User';
    if (!queryId || queryId === '0') {
      if (forceRemap && boot.existing_mapping && boot.existing_mapping.length) {
        renderMappingUI({
          columns: [],
          source_fields: boot.source_fields || {},
          target_fields: boot.target_fields || {},
          rows: []
        });
      } else if (preview) {
        preview.innerHTML = '<div class="alert alert-warning">Select a sync query first</div>';
      }
      return;
    }
    var fd = new FormData();
    fd.append('plugin_syncxora_queries_id', queryId);
    fd.append('target_itemtype', itemtype);
    postJson(pluginUrl('ajax/mapping_meta.php'), fd).then(function (data) {
      if (!data.ok) {
        if (preview) {
          preview.innerHTML = '<div class="alert alert-warning">' + escapeHtml(data.message || 'Error') + '</div>';
        }
        return;
      }
      if (forceRemap || !mappingBodyHasRows()) {
        renderMappingUI(data);
      } else {
        refreshDedupeOptions(data);
        updatePreviewOnly(data);
      }
    }).catch(function (err) {
      if (preview) {
        preview.innerHTML = '<div class="alert alert-warning">' + escapeHtml(err.message || err) + '</div>';
      }
    });
  };

  window.syncxoraBootMappingForm = function () {
    var boot = window.SYNCXORA_MAPPING_BOOTSTRAP;
    if (!boot || boot._booted) {
      return;
    }
    boot._booted = true;
    if (boot.autoload) {
      window.syncxoraLoadMappingMeta({ forceRemap: !mappingBodyHasRows() });
    }
  };

  document.addEventListener('click', function (ev) {
    if (ev.target.closest('#syncxora-load-mapping-meta')) {
      ev.preventDefault();
      window.syncxoraLoadMappingMeta({ forceRemap: true });
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      window.syncxoraBootMappingForm();
    });
  } else {
    window.syncxoraBootMappingForm();
  }
})();
