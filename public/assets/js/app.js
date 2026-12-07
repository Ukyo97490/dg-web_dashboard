/**
 * DG-Web Manager — JavaScript commun (vanilla, sans dépendance).
 */
(function () {
  'use strict';

  /** Jeton CSRF à joindre aux requêtes fetch en POST. */
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrf = csrfMeta ? csrfMeta.content : '';

  /**
   * Petit utilitaire fetch : JSON en entrée/sortie, jeton CSRF, gestion de la session expirée.
   * Exposé sous window.DG.api pour les pages qui en ont besoin.
   */
  function api(url, options) {
    options = options || {};
    var headers = { 'Accept': 'application/json' };
    if (options.method && options.method !== 'GET') {
      headers['X-CSRF-Token'] = csrf;
      headers['Content-Type'] = 'application/json';
    }
    return fetch(url, {
      method: options.method || 'GET',
      headers: headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
      credentials: 'same-origin'
    }).then(function (res) {
      if (res.status === 401) {
        window.location.href = '/login';
        throw new Error('Session expirée');
      }
      return res.json().then(function (data) {
        if (!res.ok) { throw new Error(data.error || ('Erreur ' + res.status)); }
        return data;
      });
    });
  }

  /**
   * Filtre d'un tableau : combine la pastille de statut active et le texte recherché.
   * Lignes : data-st (statut) et data-search (texte). Ligne « aucun résultat » : data-empty.
   */
  function applyTableFilter(table) {
    if (!table) { return; }
    var group = document.querySelector('[data-filters="#' + table.id + '"]');
    var active = group ? group.querySelector('button.on') : null;
    var f = active ? active.getAttribute('data-f') : 'all';
    var input = document.querySelector('[data-search-input="#' + table.id + '"]');
    var q = input ? input.value.trim().toLowerCase() : '';
    var visible = 0;
    // Lignes de tableau et cartes de la grille portent les mêmes attributs
    table.querySelectorAll('[data-st]').forEach(function (row) {
      var show = (f === 'all' || row.getAttribute('data-st') === f)
        && (q === '' || (row.getAttribute('data-search') || '').indexOf(q) !== -1);
      row.hidden = !show;
      if (show) { visible++; }
    });
    var empty = table.querySelector('[data-empty]');
    if (empty) { empty.hidden = visible > 0; }
  }

  /** Bascule Grille / Liste de la page Sites, mémorisée dans le navigateur. */
  function initViewToggle() {
    document.querySelectorAll('[data-view-toggle]').forEach(function (group) {
      var target = document.querySelector(group.getAttribute('data-view-toggle'));
      if (!target) { return; }
      function apply(view) {
        target.setAttribute('data-view', view);
        group.querySelectorAll('button[data-view]').forEach(function (b) {
          var on = b.getAttribute('data-view') === view;
          b.classList.toggle('on', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
      }
      var saved = null;
      try { saved = window.localStorage.getItem('dgm.sitesView'); } catch (e) { /* stockage indisponible */ }
      if (saved === 'grid' || saved === 'list') { apply(saved); }
      group.addEventListener('click', function (ev) {
        var btn = ev.target.closest('button[data-view]');
        if (!btn) { return; }
        apply(btn.getAttribute('data-view'));
        try { window.localStorage.setItem('dgm.sitesView', btn.getAttribute('data-view')); } catch (e) { /* ignoré */ }
      });
    });
  }

  /** Pastilles de filtre : <div data-filters="#tableau"> + boutons data-f. */
  function initFilters() {
    document.querySelectorAll('[data-filters]').forEach(function (group) {
      var table = document.querySelector(group.getAttribute('data-filters'));
      group.addEventListener('click', function (ev) {
        var btn = ev.target.closest('button[data-f]');
        if (!btn) { return; }
        group.querySelectorAll('button[data-f]').forEach(function (b) {
          var on = b === btn;
          b.classList.toggle('on', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        applyTableFilter(table);
      });
    });
  }

  /** Champ de recherche : <input data-search-input="#tableau">. */
  function initSearch() {
    document.querySelectorAll('[data-search-input]').forEach(function (input) {
      var table = document.querySelector(input.getAttribute('data-search-input'));
      input.addEventListener('input', function () { applyTableFilter(table); });
    });
  }

  /**
   * Vue d'ensemble : mise à jour légère toutes les 60 s (fragments HTML rendus par le serveur).
   * On garde le filtre et la recherche en cours. Pause quand l'onglet est caché.
   */
  function initOverviewRefresh() {
    var root = document.querySelector('[data-overview]');
    if (!root) { return; }
    var url = root.getAttribute('data-refresh-url');
    function refresh() {
      if (document.hidden) { return; }
      api(url).then(function (data) {
        ['kpis', 'rows', 'alerts'].forEach(function (key) {
          var el = document.querySelector('[data-refresh="' + key + '"]');
          if (el && typeof data[key] === 'string') { el.innerHTML = data[key]; }
        });
        applyTableFilter(document.getElementById('sites-table'));
        var count = document.querySelector('[data-alert-count]');
        if (count) {
          count.textContent = data.alertCount;
          count.hidden = !(data.alertCount > 0);
        }
        var when = document.querySelector('[data-lastcheck]');
        var dot = document.querySelector('[data-lastcheck-dot]');
        if (when && data.lastCheck) { when.textContent = data.lastCheck.label; }
        if (dot && data.lastCheck) { dot.className = 'dot ' + data.lastCheck.state; }
      }).catch(function () { /* réseau coupé : on réessaiera au prochain tour */ });
    }
    window.DG.refreshOverview = refresh; // utilisé après « Tester les agents »
    setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { refresh(); } });
  }

  /** Demande de confirmation pour les actions sensibles : <form data-confirm="Texte ?">. */
  function initConfirm() {
    document.addEventListener('submit', function (ev) {
      var msg = ev.target.getAttribute && ev.target.getAttribute('data-confirm');
      if (msg && !window.confirm(msg)) { ev.preventDefault(); }
    });
  }

  /**
   * Case « Site sans base de données » : force le contenu des sauvegardes sur « Fichiers seuls »
   * et désactive les choix qui incluent la base.
   */
  function initNoDb() {
    var box = document.querySelector('[data-no-db]');
    var select = document.querySelector('[data-backup-scope]');
    if (!box || !select) return;
    function sync() {
      Array.prototype.forEach.call(select.options, function (opt) {
        opt.disabled = box.checked && opt.value !== 'files';
      });
      if (box.checked) select.value = 'files';
    }
    box.addEventListener('change', sync);
    sync();
  }

  /**
   * Bouton « Générer dgagent.php » du formulaire d'ajout : récupère le fichier en fetch
   * et déclenche son téléchargement, sans quitter ni recharger la page (la saisie est conservée).
   */
  function initAgentGenerate() {
    document.querySelectorAll('[data-agent-generate]').forEach(function (btn) {
      var status = btn.parentNode.querySelector('[data-agent-status]');
      btn.addEventListener('click', function () {
        btn.disabled = true;
        fetch(btn.getAttribute('data-agent-generate'), {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'Accept': 'application/octet-stream' },
          body: JSON.stringify({ token: btn.getAttribute('data-token') }),
          credentials: 'same-origin'
        }).then(function (res) {
          if (!res.ok) {
            return res.json().catch(function () { return {}; }).then(function (d) {
              throw new Error(d.error || ('Erreur ' + res.status));
            });
          }
          return res.blob();
        }).then(function (blob) {
          var link = document.createElement('a');
          link.href = URL.createObjectURL(blob);
          link.download = 'dgagent.php';
          document.body.appendChild(link);
          link.click();
          setTimeout(function () { URL.revokeObjectURL(link.href); link.remove(); }, 1000);
          if (status) {
            status.textContent = 'dgagent.php téléchargé. Pensez à cliquer sur « Ajouter le site » pour enregistrer la clé.';
            status.classList.add('is-ok');
          }
        }).catch(function (err) {
          if (status) { status.textContent = err.message; status.classList.add('is-down'); }
        }).then(function () { btn.disabled = false; });
      });
    });
  }

  /**
   * Miniatures manquantes : demandées en arrière-plan, une par une (chaque capture prend
   * quelques secondes), puis affichées sans recharger la page. 4 au maximum par visite,
   * pour ménager le quota du service de captures ; le cron complète le reste.
   */
  function initAutoThumbs() {
    var queue = Array.prototype.slice.call(document.querySelectorAll('[data-thumb-auto]'), 0, 4);
    function show(el, src) {
      var img = new Image();
      img.alt = el.getAttribute('data-thumb-alt') || '';
      img.width = 640; img.height = 400; img.decoding = 'async';
      img.onload = function () { el.replaceWith(img); next(); };
      img.onerror = next;
      img.src = src;
    }
    /**
     * Repli : si le serveur n'a pas pu obtenir la capture (quota de son IP partagée épuisé),
     * le navigateur la demande lui-même au service, puis transmet l'adresse de l'image au serveur.
     */
    function viaBrowser(el, apiUrl) {
      return fetch(apiUrl, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) {
        var shot = j && j.status === 'success' && j.data && j.data.screenshot ? j.data.screenshot.url : null;
        if (!shot) { throw new Error((j && j.message) || 'service indisponible'); }
        return api(el.getAttribute('data-thumb-auto'), { method: 'POST', body: { shot: shot } });
      });
    }
    function next() {
      var el = queue.shift();
      if (!el) { return; }
      el.classList.add('is-loading');
      api(el.getAttribute('data-thumb-auto'), { method: 'POST', body: {} }).then(function (data) {
        if (!data.ok && data.fallback) { return viaBrowser(el, data.fallback); }
        return data;
      }).then(function (data) {
        el.classList.remove('is-loading');
        if (data.ok && data.src) { show(el, data.src); return; }
        if (data.error) { el.title = data.error; }
        next();
      }).catch(function (err) {
        el.classList.remove('is-loading');
        el.title = 'Capture impossible : ' + err.message;
        next();
      });
    }
    next();

    // Bouton « Actualiser la miniature » (fiche site) : même chemin, avec le repli par le navigateur
    document.querySelectorAll('[data-thumb-refresh]').forEach(function (btn) {
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        var url = btn.getAttribute('data-thumb-refresh');
        var label = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Capture en cours…';
        var fake = { getAttribute: function () { return url; } };
        api(url, { method: 'POST', body: { force: true } }).then(function (data) {
          if (!data.ok && data.fallback) { return viaBrowser(fake, data.fallback); }
          return data;
        }).then(function (data) {
          if (data.ok) { window.location.reload(); return; }
          throw new Error(data.error || 'échec');
        }).catch(function (err) {
          btn.disabled = false;
          btn.textContent = label;
          window.alert('Capture impossible : ' + err.message);
        });
      });
    });
  }

  /**
   * Sauvegardes en cours affichées sur la page : on les fait avancer étape par étape
   * (une requête = une partie), en affichant la progression. Si la page est fermée, le cron prend le relais.
   */
  function initBackupSteps() {
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-backup-step]'));
    if (!rows.length) { return; }
    var changed = false;
    function run(row) {
      var progress = row.querySelector('[data-backup-progress]');
      return api(row.getAttribute('data-backup-step'), { method: 'POST', body: {} }).then(function (r) {
        if (progress) { progress.textContent = r.error || r.progress || ''; }
        if (r.status === 'busy') {
          // Le cron (ou un autre onglet) fait l'étape en cours : on réessaie dans 3 s
          return new Promise(function (resolve) { setTimeout(resolve, 3000); }).then(function () { return run(row); });
        }
        if (r.status === 'running' || r.status === 'pending') { return run(row); }
        changed = true;
      });
    }
    var chain = Promise.resolve();
    rows.forEach(function (row) {
      chain = chain.then(function () { return run(row); });
    });
    chain.catch(function (err) {
      var p = rows[0].querySelector('[data-backup-progress]');
      if (p) { p.textContent = 'Interrompu (' + err.message + ') : le cron reprendra la sauvegarde.'; }
    }).then(function () {
      if (changed) { window.location.reload(); }
    });
  }

  /**
   * Bouton « Tester les agents » (vue d'ensemble) : interroge l'agent de chaque site,
   * 3 à la fois, affiche le résultat site par site, puis rafraîchit les compteurs et le tableau.
   */
  function initAgentsTest() {
    var btn = document.querySelector('[data-agents-test]');
    var panel = document.querySelector('[data-agents-results]');
    if (!btn || !panel) { return; }
    var list = panel.querySelector('[data-agents-list]');
    var summary = panel.querySelector('[data-agents-summary]');
    panel.querySelector('[data-agents-close]').addEventListener('click', function () { panel.hidden = true; });

    btn.addEventListener('click', function () {
      var sites = JSON.parse(btn.getAttribute('data-agents-test'));
      btn.disabled = true;
      btn.textContent = 'Test en cours…';
      panel.hidden = false;
      list.innerHTML = '';
      var ok = 0, done = 0;

      var items = sites.map(function (s) {
        var li = document.createElement('li');
        li.innerHTML = '<span class="badge neutral"><span class="dot"></span><span data-st>En attente</span></span>'
          + '<a class="agents-name"></a><span class="agents-msg muted small"></span>';
        li.querySelector('.agents-name').textContent = s.name;
        li.querySelector('.agents-name').href = s.href;
        list.appendChild(li);
        return { site: s, li: li };
      });
      function setState(item, cls, label, msg) {
        var badge = item.li.querySelector('.badge');
        badge.className = 'badge ' + cls;
        badge.querySelector('[data-st]').textContent = label;
        item.li.querySelector('.agents-msg').textContent = msg || '';
      }
      function update() {
        summary.textContent = done < items.length
          ? done + ' / ' + items.length + ' testés'
          : ok + ' / ' + items.length + ' agents joignables';
      }
      var queue = items.slice();
      function worker() {
        var item = queue.shift();
        if (!item) { return Promise.resolve(); }
        setState(item, 'warn', 'Test…', '');
        return api(item.site.url, { method: 'POST', body: {} }).then(function (r) {
          if (r.ok) { ok++; setState(item, 'ok', 'Joignable', r.message); }
          else { setState(item, 'down', 'Échec', r.message); }
        }).catch(function (err) {
          setState(item, 'down', 'Échec', err.message);
        }).then(function () { done++; update(); return worker(); });
      }
      update();
      Promise.all([worker(), worker(), worker()]).then(function () {
        btn.disabled = false;
        btn.textContent = 'Tester les agents';
        if (window.DG.refreshOverview) { window.DG.refreshOverview(); }
      });
    });
  }

  window.DG = { api: api, csrf: csrf };
  document.addEventListener('DOMContentLoaded', function () {
    initFilters();
    initSearch();
    initConfirm();
    initOverviewRefresh();
    initAgentGenerate();
    initNoDb();
    initViewToggle();
    initAutoThumbs();
    initBackupSteps();
    initAgentsTest();
  });
})();
