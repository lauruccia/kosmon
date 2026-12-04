<?php
/**
 * KMoney — nuova sidebar utente (04/12/2026).
 * Caricare questo singolo file nella cartella pubblica del sito, aprirlo e
 * inserire la chiave fornita con il rilascio. GET controlla, POST applica.
 * Nessuna migration e nessun SQL. Non modifica saldi, permessi o rotte.
 * Backup privato, controllo dei conflitti, ripristino e rimozione dello script.
 */
declare(strict_types=1);

const KM_CUSTOMER_SIDEBAR_KEY_HASH = 'f47a4f185b10c646676e34398914d7293d915848b1a13e914947820beac842be';
const KM_CUSTOMER_SIDEBAR_EXPIRES = '2027-01-03T23:59:59+01:00';
const KM_CUSTOMER_SIDEBAR_PAYLOAD = 'eyJyZXNvdXJjZXMvdmlld3MvbGF5b3V0cy9wb3J0YWwuYmxhZGUucGhwIjp7Im1vZGUiOiJwYXRjaCIsImh1bmtzIjpbWyIgICAgPGxpbmsgaHJlZj1cImh0dHBzOi8vY2RuLmpzZGVsaXZyLm5ldC9ucG0vdG9tLXNlbGVjdEAyLjMuMS9kaXN0L2Nzcy90b20tc2VsZWN0Lm1pbi5jc3NcIiByZWw9XCJzdHlsZXNoZWV0XCI+IiwiICAgIEBpZighYXV0aCgpLT51c2VyKCk/LT5jYW5BY2Nlc3NCYWNrb2ZmaWNlKCkpXG4gICAgICAgIEBpbmNsdWRlKCdwYXJ0aWFscy5jdXN0b21lci1uYXZpZ2F0aW9uLXN0eWxlcycpXG4gICAgQGVuZGlmXG4gICAgPGxpbmsgaHJlZj1cImh0dHBzOi8vY2RuLmpzZGVsaXZyLm5ldC9ucG0vdG9tLXNlbGVjdEAyLjMuMS9kaXN0L2Nzcy90b20tc2VsZWN0Lm1pbi5jc3NcIiByZWw9XCJzdHlsZXNoZWV0XCI+Il0sWyIgICAgICAgIC8qIOKUgOKUgCBTaWRlYmFyIGdydXBwaSBjb2xsYXNzYWJpbGkg4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSA4pSAICovIiwiICAgICAgICBAaWYoISRpc0JhY2tvZmZpY2UpXG4gICAgICAgICAgICBAaW5jbHVkZSgncGFydGlhbHMuY3VzdG9tZXItbmF2aWdhdGlvbi1zY3JpcHQnKVxuICAgICAgICBAZW5kaWZcblxuICAgICAgICAvKiDilIDilIAgU2lkZWJhciBncnVwcGkgY29sbGFzc2FiaWxpIOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgOKUgCAqLyJdLFsiICAgICAgICAgICAgdmFyIExTX0tFWSA9ICdrbS1uYXYtZ3JvdXBzJztcbiIsIiAgICAgICAgICAgIHZhciBMU19LRVkgPSAna20tbmF2LWdyb3Vwcyc7XG4gICAgICAgICAgICBpZiAoZG9jdW1lbnQucXVlcnlTZWxlY3RvcignLmN1c3RvbWVyLW5hdmlnYXRpb24nKSkgcmV0dXJuO1xuIl0sWyIgICAgICAgICAgICB2YXIgcGFpcnMgPSBbXTtcbiIsIiAgICAgICAgICAgIHZhciBwYWlycyA9IFtdO1xuICAgICAgICAgICAgaWYgKGRvY3VtZW50LnF1ZXJ5U2VsZWN0b3IoJy5jdXN0b21lci1uYXZpZ2F0aW9uJykpIHJldHVybjtcbiJdXX0sInJlc291cmNlcy92aWV3cy9wYXJ0aWFscy9jdXN0b21lci1uYXZpZ2F0aW9uLXN0eWxlcy5ibGFkZS5waHAiOnsibW9kZSI6Im5ldyIsImNvbnRlbnQiOiI8c3R5bGU+XG4gICAgLyogTWVudSBjbGllbnRpLCBhemllbmRlIGUgZGVsZWdhdGk6IG5lc3N1bmEgcmVnb2xhIHZpZW5lIGFwcGxpY2F0YSBhbCBiYWNrb2ZmaWNlLiAqL1xuICAgIGJvZHkuaGFzLWJvdHRvbS1uYXYgeyAtLW5hdi13OiAyNjhweDsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhciB7IGJhY2tncm91bmQ6ICMxMDIzM2Y7IHBhZGRpbmc6IDIycHggMTRweDsgb3ZlcmZsb3cteDogaGlkZGVuOyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyOjpiZWZvcmUsIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhcjo6YWZ0ZXIgeyBkaXNwbGF5OiBub25lOyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLWlubmVyIHsgZ3JpZC10ZW1wbGF0ZS1jb2x1bW5zOiBtaW5tYXgoMCwgMWZyKTsgZ2FwOiAyMHB4OyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLWlubmVyID4gKiwgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLXBhbmVsID4gKiB7IG1pbi13aWR0aDogMDsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuYnJhbmQtbG9ja3VwIHsgcGFkZGluZzogMnB4IDEwcHggOHB4OyBib3JkZXI6IDA7IGJvcmRlci1yYWRpdXM6IDA7IGJhY2tncm91bmQ6IHRyYW5zcGFyZW50OyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5icmFuZC1tYXJrIHsgd2lkdGg6IDQwcHg7IGhlaWdodDogNDJweDsgYm9yZGVyLXJhZGl1czogMTFweDsgYm94LXNoYWRvdzogbm9uZTsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuYnJhbmQtY29weSBzbWFsbCB7IGNvbG9yOiAjYTRiNWNkOyBmb250LXNpemU6IDlweDsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhci1wYW5lbCB7IHBhZGRpbmc6IDA7IGJhY2tncm91bmQ6IHRyYW5zcGFyZW50OyBib3JkZXI6IDA7IGJvcmRlci1yYWRpdXM6IDA7IH1cbiAgICAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXItcGFuZWwgPiAuc2lkZWJhci1zZWN0aW9uLWxhYmVsIHsgcGFkZGluZzogMCAxMHB4OyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLXBhbmVsOmhhcyguY3VzdG9tZXItbmF2aWdhdGlvbikgPiAuc2lkZWJhci1zZWN0aW9uLWxhYmVsLFxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhci1wYW5lbDpoYXMoPiAuc2lkZWJhci1ub3RlKSB7IGRpc3BsYXk6IG5vbmU7IH1cbiAgICAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXItcGFuZWw6aGFzKC5zaWRlYmFyLXVzZXIpIHsgcGFkZGluZy10b3A6IDE2cHg7IGJvcmRlci10b3A6IDFweCBzb2xpZCAjMmEzYzU2OyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLXVzZXIgeyBwYWRkaW5nOiAwIDEwcHg7IG1hcmdpbi1ib3R0b206IDE0cHg7IH1cbiAgICAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXItdXNlciA+IGRpdiB7IG1pbi13aWR0aDogMDsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhci11c2VyIHNwYW4geyBvdmVyZmxvdy13cmFwOiBhbnl3aGVyZTsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhciAuc2lkZWJhci1saW5rIHtcbiAgICAgICAgbWluLXdpZHRoOiAwOyBib3JkZXItcmFkaXVzOiA2cHg7IGJveC1zaGFkb3c6IG5vbmU7IHBvc2l0aW9uOiByZWxhdGl2ZTsgZ2FwOiAxMHB4O1xuICAgICAgICBwYWRkaW5nOiA5cHggMTBweDsgZm9udC1zaXplOiAxM3B4OyBmb250LXdlaWdodDogNTAwOyBjb2xvcjogI2M1ZDBlMjtcbiAgICB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyLWxpbmsgPiBzcGFuOm50aC1jaGlsZCgyKSB7IG1pbi13aWR0aDogMDsgb3ZlcmZsb3ctd3JhcDogYW55d2hlcmU7IH1cbiAgICAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXIgLnNpZGViYXItbGluazpob3ZlciB7IGNvbG9yOiAjZmZmOyBiYWNrZ3JvdW5kOiAjMWIzMzUzOyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyIC5zaWRlYmFyLWxpbmsuYWN0aXZlIHsgY29sb3I6ICNmZmY7IGJhY2tncm91bmQ6ICMyNDQ1NzE7IGJveC1zaGFkb3c6IG5vbmU7IGZvbnQtd2VpZ2h0OiA2MDA7IH1cbiAgICAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXIgLnNpZGViYXItbGluay5hY3RpdmU6OmJlZm9yZSB7XG4gICAgICAgIGNvbnRlbnQ6ICcnOyBwb3NpdGlvbjogYWJzb2x1dGU7IGxlZnQ6IDA7IHRvcDogMTBweDsgYm90dG9tOiAxMHB4OyB3aWR0aDogM3B4OyBib3JkZXItcmFkaXVzOiAycHg7IGJhY2tncm91bmQ6ICM4MGFkZmY7XG4gICAgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhciAuc2lkZWJhci1saW5rIC5uYXYtaWNvbiB7XG4gICAgICAgIHdpZHRoOiAyMHB4OyBoZWlnaHQ6IDIwcHg7IGJhY2tncm91bmQ6IHRyYW5zcGFyZW50OyBib3JkZXItcmFkaXVzOiAwOyBjb2xvcjogaW5oZXJpdDtcbiAgICB9XG4gICAgLmN1c3RvbWVyLW5hdmlnYXRpb24geyBnYXA6IDIwcHg7IGdyaWQtdGVtcGxhdGUtY29sdW1uczogbWlubWF4KDAsIDFmcik7IH1cbiAgICAuY3VzdG9tZXItbmF2LXNlY3Rpb24sIC5jdXN0b21lci1uYXYtaXRlbXMgeyBkaXNwbGF5OiBncmlkOyBncmlkLXRlbXBsYXRlLWNvbHVtbnM6IG1pbm1heCgwLCAxZnIpOyBnYXA6IDNweDsgbWluLXdpZHRoOiAwOyB9XG4gICAgLmN1c3RvbWVyLW5hdi1oZWFkaW5nIHsgbWFyZ2luOiAwOyBwYWRkaW5nOiAwIDEwcHggNnB4OyBmb250LXNpemU6IDEwcHg7IGZvbnQtd2VpZ2h0OiA2MDA7IGxldHRlci1zcGFjaW5nOiAuMWVtOyBjb2xvcjogIzlkYjBjYTsgdGV4dC10cmFuc2Zvcm06IHVwcGVyY2FzZTsgfVxuICAgIC5jdXN0b21lci1uYXYtdW5pdCB7IG1pbi13aWR0aDogMDsgfVxuICAgIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhciAuY3VzdG9tZXItbmF2LXRyaWdnZXIgeyBkaXNwbGF5OiBmbGV4OyB3aWR0aDogMTAwJTsgdGV4dC1hbGlnbjogbGVmdDsgYm9yZGVyOiAwOyBiYWNrZ3JvdW5kOiB0cmFuc3BhcmVudDsgY3Vyc29yOiBwb2ludGVyOyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyIC5jdXN0b21lci1uYXYtdHJpZ2dlcjpob3ZlciB7IGJhY2tncm91bmQ6ICMxYjMzNTM7IH1cbiAgICAuY3VzdG9tZXItbmF2LWljb24geyB3aWR0aDogMThweDsgaGVpZ2h0OiAxOHB4OyBkaXNwbGF5OiBibG9jazsgZmxleC1zaHJpbms6IDA7IH1cbiAgICAuY3VzdG9tZXItbmF2LXRyaWdnZXIgPiAuY3VzdG9tZXItbmF2LWljb24geyBtYXJnaW4tbGVmdDogYXV0bzsgd2lkdGg6IDE0cHg7IGhlaWdodDogMTRweDsgdHJhbnNpdGlvbjogdHJhbnNmb3JtIC4xNnM7IH1cbiAgICAuY3VzdG9tZXItbmF2LXRyaWdnZXJbYXJpYS1leHBhbmRlZD1cInRydWVcIl0gPiAuY3VzdG9tZXItbmF2LWljb24geyB0cmFuc2Zvcm06IHJvdGF0ZSg5MGRlZyk7IH1cbiAgICAuY3VzdG9tZXItbmF2LXRyaWdnZXI6Zm9jdXMtdmlzaWJsZSwgLmN1c3RvbWVyLW5hdmlnYXRpb24gYTpmb2N1cy12aXNpYmxlIHsgb3V0bGluZTogMnB4IHNvbGlkICM4MGFkZmY7IG91dGxpbmUtb2Zmc2V0OiAycHg7IH1cbiAgICAuY3VzdG9tZXItbmF2LXNlYXJjaCB7IGRpc3BsYXk6IGZsZXg7IGFsaWduLWl0ZW1zOiBjZW50ZXI7IGdhcDogOHB4OyBwYWRkaW5nOiA5cHggMTBweDsgYm9yZGVyLXJhZGl1czogN3B4OyBjb2xvcjogI2E4YjljZjsgYmFja2dyb3VuZDogIzFkMzA0YjsgfVxuICAgIC5jdXN0b21lci1uYXYtc2VhcmNoIGlucHV0IHsgd2lkdGg6IDEwMCU7IG1pbi13aWR0aDogMDsgcGFkZGluZzogMDsgYm9yZGVyOiAwOyBib3JkZXItcmFkaXVzOiAwOyBib3gtc2hhZG93OiBub25lOyBiYWNrZ3JvdW5kOiB0cmFuc3BhcmVudDsgY29sb3I6ICNmZmY7IGZvbnQ6IGluaGVyaXQ7IGZvbnQtc2l6ZTogMTJweDsgfVxuICAgIC5jdXN0b21lci1uYXYtc2VhcmNoIGlucHV0OjpwbGFjZWhvbGRlciB7IGNvbG9yOiAjYThiOWNmOyB9XG4gICAgLmN1c3RvbWVyLW5hdi1zZWFyY2ggaW5wdXQ6Zm9jdXMgeyBiYWNrZ3JvdW5kOiB0cmFuc3BhcmVudDsgYm94LXNoYWRvdzogbm9uZTsgfVxuICAgIC5jdXN0b21lci1uYXYtc2VhcmNoOmZvY3VzLXdpdGhpbiB7IG91dGxpbmU6IDJweCBzb2xpZCAjODBhZGZmOyBvdXRsaW5lLW9mZnNldDogMnB4OyB9XG4gICAgLmN1c3RvbWVyLW5hdi1jaGlsZHJlbiB7IGRpc3BsYXk6IGdyaWQ7IGdhcDogMnB4OyBtYXJnaW46IDJweCAwIDVweCAyNXB4OyBwYWRkaW5nOiAwOyB9XG4gICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyIC5jdXN0b21lci1uYXYtY2hpbGRyZW4gLnNpZGViYXItbGluayB7IGZvbnQtc2l6ZTogMTJweDsgcGFkZGluZzogOHB4IDEwcHg7IH1cbiAgICAuY3VzdG9tZXItbmF2LWVtcHR5IHsgbWFyZ2luOiAwOyBwYWRkaW5nOiA4cHggMTBweDsgY29sb3I6ICNjNWQwZTI7IGZvbnQtc2l6ZTogMTJweDsgfVxuICAgIC5jdXN0b21lci1uYXZpZ2F0aW9uIFtoaWRkZW5dLCAuY3VzdG9tZXItbmF2LWVtcHR5W2hpZGRlbl0geyBkaXNwbGF5OiBub25lICFpbXBvcnRhbnQ7IH1cbiAgICBAbWVkaWEgKG1pbi13aWR0aDogNzY5cHgpIHtcbiAgICAgICAgaHRtbC5uYXYtcmFpbCBib2R5Lmhhcy1ib3R0b20tbmF2IHsgLS1uYXYtdzogNjhweDsgfVxuICAgICAgICBodG1sLm5hdi1yYWlsIC5oYXMtYm90dG9tLW5hdiAuc2lkZWJhciB7IHBhZGRpbmc6IDIwcHggOHB4OyB9XG4gICAgICAgIGh0bWwubmF2LXJhaWwgLmhhcy1ib3R0b20tbmF2IC5icmFuZC1sb2NrdXAgeyBwYWRkaW5nOiAwOyB9XG4gICAgICAgIGh0bWwubmF2LXJhaWwgLmhhcy1ib3R0b20tbmF2IC5icmFuZC1tYXJrIHsgd2lkdGg6IDM4cHg7IH1cbiAgICAgICAgaHRtbC5uYXYtcmFpbCAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXItcGFuZWwgeyBwYWRkaW5nOiAwOyB9XG4gICAgICAgIGh0bWwubmF2LXJhaWwgLmN1c3RvbWVyLW5hdi1zZWFyY2gsIGh0bWwubmF2LXJhaWwgLmN1c3RvbWVyLW5hdi1oZWFkaW5nLFxuICAgICAgICBodG1sLm5hdi1yYWlsIC5jdXN0b21lci1uYXYtdHJpZ2dlciA+IC5jdXN0b21lci1uYXYtaWNvbiwgaHRtbC5uYXYtcmFpbCAuY3VzdG9tZXItbmF2LWNoaWxkcmVuIHsgZGlzcGxheTogbm9uZTsgfVxuICAgICAgICBodG1sLm5hdi1yYWlsIC5jdXN0b21lci1uYXYtdW5pdC5jb250YWlucy1jdXJyZW50ID4gLmN1c3RvbWVyLW5hdi10cmlnZ2VyIHsgYmFja2dyb3VuZDogIzI0NDU3MTsgfVxuICAgICAgICBodG1sLm5hdi1yYWlsIC5jdXN0b21lci1uYXZpZ2F0aW9uIHsgZ2FwOiAxNHB4OyB9XG4gICAgICAgIGh0bWwubmF2LXJhaWwgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyIC5zaWRlYmFyLWxpbmsgeyBtaW4taGVpZ2h0OiA0MHB4OyB9XG4gICAgfVxuICAgIEBtZWRpYSAobWF4LXdpZHRoOiA3NjhweCkgeyAuaGFzLWJvdHRvbS1uYXYgLnNpZGViYXIgeyB3aWR0aDogbWluKDI5MHB4LCA5MHZ3KTsgfSB9XG4gICAgQG1lZGlhIChwb2ludGVyOiBjb2Fyc2UpIHtcbiAgICAgICAgLmhhcy1ib3R0b20tbmF2IC5zaWRlYmFyIC5zaWRlYmFyLWxpbmsgeyBtaW4taGVpZ2h0OiA0NHB4OyB9XG4gICAgICAgIC5jdXN0b21lci1uYXYtc2VhcmNoIHsgbWluLWhlaWdodDogNDRweDsgfVxuICAgICAgICAuY3VzdG9tZXItbmF2LXNlYXJjaCBpbnB1dCB7IGZvbnQtc2l6ZTogMTZweDsgfVxuICAgIH1cbiAgICBAbWVkaWEgKHByZWZlcnMtcmVkdWNlZC1tb3Rpb246IHJlZHVjZSkgeyAuY3VzdG9tZXItbmF2LXRyaWdnZXIgPiAuY3VzdG9tZXItbmF2LWljb24geyB0cmFuc2l0aW9uOiBub25lOyB9IH1cbjwvc3R5bGU+XG4ifSwicmVzb3VyY2VzL3ZpZXdzL3BhcnRpYWxzL2N1c3RvbWVyLW5hdmlnYXRpb24tc2NyaXB0LmJsYWRlLnBocCI6eyJtb2RlIjoibmV3IiwiY29udGVudCI6Ii8qIFNvbG8gcHJlc2VudGF6aW9uZTogdHV0dGkgaSBsaW5rIGUgaSBiYWRnZSBzb25vIHF1ZWxsaSBhdXRvcml6emF0aSBkYWwgc2VydmVyLiAqL1xuKGZ1bmN0aW9uICgpIHtcbiAgICB2YXIgbmF2ID0gZG9jdW1lbnQucXVlcnlTZWxlY3RvcignLnNpZGViYXItbmF2Jyk7XG4gICAgaWYgKCFuYXYgfHwgIWRvY3VtZW50LmJvZHkuY2xhc3NMaXN0LmNvbnRhaW5zKCdoYXMtYm90dG9tLW5hdicpKSByZXR1cm47XG4gICAgdmFyIGVudHJpZXMgPSBBcnJheS5mcm9tKG5hdi5xdWVyeVNlbGVjdG9yQWxsKCdhLnNpZGViYXItbGluaycpKS5tYXAoZnVuY3Rpb24gKGxpbmspIHtcbiAgICAgICAgdmFyIGdyb3VwID0gbGluay5jbG9zZXN0KCcubmF2LWdyb3VwJyk7XG4gICAgICAgIHZhciBsYWJlbCA9IGxpbmsucXVlcnlTZWxlY3Rvcignc3BhbjpudGgtY2hpbGQoMiknKTtcbiAgICAgICAgcmV0dXJuIHsgbGluazogbGluaywgZ3JvdXA6IGdyb3VwID8gKGdyb3VwLmRhdGFzZXQuZ3JvdXAgfHwgJ2NvbnRvJykgOiAnYWx0cm8nLCBuYW1lOiBsYWJlbCA/IGxhYmVsLnRleHRDb250ZW50LnRyaW0oKSA6IGxpbmsudGV4dENvbnRlbnQudHJpbSgpLCB1c2VkOiBmYWxzZSB9O1xuICAgIH0pO1xuICAgIGlmICghZW50cmllcy5sZW5ndGgpIHsgbmF2LnJlcGxhY2VDaGlsZHJlbigpOyBuYXYuY2xhc3NMaXN0LmFkZCgnY3VzdG9tZXItbmF2aWdhdGlvbicpOyByZXR1cm47IH1cbiAgICB2YXIgc2hhcGVzID0ge1xuICAgICAgICBob21lOiAnPHBhdGggZD1cIm0zIDEwIDktNyA5IDd2MTFoLTd2LTdoLTR2N0gzVjEwWlwiLz4nLFxuICAgICAgICB0cmFuc2ZlcjogJzxwYXRoIGQ9XCJNMyA3aDE4bS00LTQgNCA0LTQgNE0yMSAxN0gzbTQtNC00IDQgNCA0XCIvPicsXG4gICAgICAgIHdhbGxldDogJzxyZWN0IHg9XCIzXCIgeT1cIjVcIiB3aWR0aD1cIjE4XCIgaGVpZ2h0PVwiMTVcIiByeD1cIjJcIi8+PHBhdGggZD1cIk0zIDloMThtLTUgNWg1TTcgNVYzaDExXCIvPicsXG4gICAgICAgIGJlbGw6ICc8cGF0aCBkPVwiTTE4IDhhNiA2IDAgMCAwLTEyIDBjMCA3LTMgNy0zIDloMThjMC0yLTMtMi0zLTltLTggMTJoNFwiLz4nLFxuICAgICAgICB1cDogJzxwYXRoIGQ9XCJNMTIgMjFWM20tNyA3IDctNyA3IDdcIi8+JyxcbiAgICAgICAgZG93bjogJzxwYXRoIGQ9XCJNMTIgM3YxOG0tNy03IDcgNyA3LTdcIi8+JyxcbiAgICAgICAgY2FyZDogJzxyZWN0IHg9XCIyXCIgeT1cIjRcIiB3aWR0aD1cIjIwXCIgaGVpZ2h0PVwiMTZcIiByeD1cIjJcIi8+PHBhdGggZD1cIk0yIDEwaDIwbS0xNiA1aDNcIi8+JyxcbiAgICAgICAgYnVpbGRpbmc6ICc8cmVjdCB4PVwiNFwiIHk9XCIzXCIgd2lkdGg9XCIxNlwiIGhlaWdodD1cIjE4XCIgcng9XCIyXCIvPjxwYXRoIGQ9XCJNOSAyMXYtNGg2djRNOCA3aDFtNiAwaDFNOCAxMWgxbTYgMGgxXCIvPicsXG4gICAgICAgIHN0b3JlOiAnPHBhdGggZD1cIk0zIDEwdjExaDE4VjEwTTIgMTBsMi03aDE2bDIgN005IDIxdi03aDZ2N00yIDEwYTMgMyAwIDAgMCA1IDIgMyAzIDAgMCAwIDUgMCAzIDMgMCAwIDAgNSAwIDMgMyAwIDAgMCA1LTJcIi8+JyxcbiAgICAgICAgY2FydDogJzxwYXRoIGQ9XCJNMiAzaDNsMyAxM2gxMWwzLTlINlwiLz48Y2lyY2xlIGN4PVwiOVwiIGN5PVwiMjFcIiByPVwiMVwiLz48Y2lyY2xlIGN4PVwiMThcIiBjeT1cIjIxXCIgcj1cIjFcIi8+JyxcbiAgICAgICAgYm94OiAnPHBhdGggZD1cIm0zIDcgOS01IDkgNXYxMGwtOSA1LTktNVY3Wm0wIDAgOSA1IDktNU0xMiAxMnYxME03IDQuOCAxNyAxMFwiLz4nLFxuICAgICAgICBjYWxlbmRhcjogJzxyZWN0IHg9XCIzXCIgeT1cIjVcIiB3aWR0aD1cIjE4XCIgaGVpZ2h0PVwiMTZcIiByeD1cIjJcIi8+PHBhdGggZD1cIk0xNiAzdjRNOCAzdjRNMyAxMWgxOG0tMTMgNGgzbTIgM2gzXCIvPicsXG4gICAgICAgIHFyOiAnPHBhdGggZD1cIk0zIDNoNnY2SDNWM1ptMTIgMGg2djZoLTZWM1pNMyAxNWg2djZIM3YtNlptMTIgMGgzdjNoM3YzaC02di02Wk0xMiAzdjNtMCA2aDNtNiAwdjNNMyAxMmgzbTYgNnYzXCIvPicsXG4gICAgICAgIGxpbms6ICc8cGF0aCBkPVwibTEwIDEzIDQtNG0tNyA1LTIgMmE0IDQgMCAwIDAgNiA2bDQtNGE0IDQgMCAwIDAgMC02bTItMiAyLTJhNCA0IDAgMCAwLTYtNmwtNCA0YTQgNCAwIDAgMCAwIDZcIi8+JyxcbiAgICAgICAgc2hpZWxkOiAnPHBhdGggZD1cIk0xMiAyMnM4LTQgOC0xMVY1bC04LTMtOCAzdjZjMCA3IDggMTEgOCAxMVpcIi8+PHBhdGggZD1cIm05IDEyIDIgMiA0LTRcIi8+JyxcbiAgICAgICAgY2hhcnQ6ICc8cGF0aCBkPVwiTTMgM3YxOGgxOE03IDE2di01bTUgNVY3bTUgOXYtOFwiLz4nLFxuICAgICAgICB1c2VyczogJzxjaXJjbGUgY3g9XCI5XCIgY3k9XCI3XCIgcj1cIjRcIi8+PHBhdGggZD1cIk0xNiAyMXYtMmE0IDQgMCAwIDAtNC00SDZhNCA0IDAgMCAwLTQgNHYybTIwIDB2LTJhNCA0IDAgMCAwLTMtMy44N00xNSAzLjEzYTQgNCAwIDAgMSAwIDcuNzVcIi8+JyxcbiAgICAgICAgaGVscDogJzxjaXJjbGUgY3g9XCIxMlwiIGN5PVwiMTJcIiByPVwiOVwiLz48cGF0aCBkPVwiTTkuNSA5YTIuNSAyLjUgMCAwIDEgNSAuNWMwIDItMi41IDItMi41IDRNMTIgMTd2LjFcIi8+JyxcbiAgICAgICAgZmlsZTogJzxwYXRoIGQ9XCJNMTQgMkg1djIwaDE0VjdsLTUtNVptMCAwdjZoNU04IDEyaDhtLTggNGg4XCIvPicsXG4gICAgICAgIGdpZnQ6ICc8cmVjdCB4PVwiM1wiIHk9XCI4XCIgd2lkdGg9XCIxOFwiIGhlaWdodD1cIjRcIiByeD1cIjFcIi8+PHBhdGggZD1cIk01IDEydjloMTR2LTlNMTIgOHYxM20wLTEzQzMgOCA3LTIgMTIgOFptMCAwYzkgMCA1LTEwIDAgMFpcIi8+JyxcbiAgICAgICAgY2xvY2s6ICc8Y2lyY2xlIGN4PVwiMTJcIiBjeT1cIjEyXCIgcj1cIjlcIi8+PHBhdGggZD1cIk0xMiA3djVsMyAyXCIvPicsXG4gICAgICAgIHNlYXJjaDogJzxjaXJjbGUgY3g9XCIxMC41XCIgY3k9XCIxMC41XCIgcj1cIjdcIi8+PHBhdGggZD1cIm0xNiAxNiA1IDVcIi8+JyxcbiAgICAgICAgY2hldnJvbjogJzxwYXRoIGQ9XCJtOSA1IDcgNy03IDdcIi8+J1xuICAgIH07XG4gICAgZnVuY3Rpb24gaWNvbihuYW1lKSB7IHJldHVybiAnPHN2ZyBjbGFzcz1cImN1c3RvbWVyLW5hdi1pY29uXCIgdmlld0JveD1cIjAgMCAyNCAyNFwiIGZpbGw9XCJub25lXCIgc3Ryb2tlPVwiY3VycmVudENvbG9yXCIgc3Ryb2tlLXdpZHRoPVwiMS43XCIgc3Ryb2tlLWxpbmVjYXA9XCJyb3VuZFwiIHN0cm9rZS1saW5lam9pbj1cInJvdW5kXCIgYXJpYS1oaWRkZW49XCJ0cnVlXCI+JyArIChzaGFwZXNbbmFtZV0gfHwgc2hhcGVzLmZpbGUpICsgJzwvc3ZnPic7IH1cbiAgICBmdW5jdGlvbiBub3JtYWxpemUodGV4dCkgeyByZXR1cm4gdGV4dC5ub3JtYWxpemUoJ05GRCcpLnJlcGxhY2UoL1tcXHUwMzAwLVxcdTAzNmZdL2csICcnKS50b0xvY2FsZUxvd2VyQ2FzZSgnaXQnKS50cmltKCk7IH1cbiAgICBmdW5jdGlvbiBwYXRoKGhyZWYpIHsgdHJ5IHsgcmV0dXJuIG5ldyBVUkwoaHJlZiwgbG9jYXRpb24uaHJlZikucGF0aG5hbWUucmVwbGFjZSgvXFwvJC8sICcnKTsgfSBjYXRjaCAoZSkgeyByZXR1cm4gJyc7IH0gfVxuICAgIHZhciBzeW1ib2xzID0geyBIb21lOidob21lJywgRGVsZWdhdG86J2hvbWUnLCBNb3ZpbWVudGk6J3RyYW5zZmVyJywgV2FsbGV0Oid3YWxsZXQnLCBSaWNoaWVzdGU6J2JlbGwnLCAnSW52aWEgS1knOid1cCcsICdQYWdhIENvZGljZSc6J3FyJywgUmF0ZWl6emE6J2NhbGVuZGFyJywgUHJvZ3JhbW1hdGk6J2Nsb2NrJywgQ29tcGVuc2E6J3RyYW5zZmVyJywgJ1FSIGNvbiBpbXBvcnRvJzoncXInLCBORkM6J2NhcmQnLCBDb2RpY2U6J3FyJywgJ0xpbmsgcGFnYW1lbnRvJzonbGluaycsICdSaWNhcmljYSBLWSc6J3dhbGxldCcsICdDYXJkIE5GQyc6J2NhcmQnLCBGaWRvOidzaGllbGQnLCBTb3R0b2NvbnRpOid1c2VycycsIERpcmVjdG9yeTonYnVpbGRpbmcnLCBTaG9wOidzdG9yZScsIENhcnJlbGxvOidjYXJ0JywgJ0kgbWllaSBvcmRpbmknOidib3gnLCAnT3JkaW5pIHJpY2V2dXRpJzonYm94JywgJ09mZmVydGUgZGVsbGEgc2V0dGltYW5hJzonZ2lmdCcsICdJbCBtaW8gcGlhbm8nOidmaWxlJywgQW5udW5jaTonZmlsZScsICdJbnZpdGEgdW4gYW1pY28nOidnaWZ0JywgXCJTZWduYWxhIHVuJ2F6aWVuZGFcIjonYnVpbGRpbmcnLCBSZXBvcnQ6J2NoYXJ0JywgQXNzaXN0ZW56YTonaGVscCcsICdMYXZvcmEgY29uIG5vaSc6J3VzZXJzJywgU2ljdXJlenphOidzaGllbGQnLCBBY2Nlc3NpOidzaGllbGQnLCBOb3RpZmljaGU6J2JlbGwnLCBCZW5lZmljaWFyaTondXNlcnMnLCAnQ2FtYmlhIGVtYWlsJzonZmlsZScsICdJbCBtaW8gcHJvZmlsbyc6J3VzZXJzJywgJ1Byb2ZpbG8gYXppZW5kYSc6J2J1aWxkaW5nJyB9O1xuICAgIGRvY3VtZW50LnF1ZXJ5U2VsZWN0b3JBbGwoJy5zaWRlYmFyIGEuc2lkZWJhci1saW5rJykuZm9yRWFjaChmdW5jdGlvbiAobGluaykge1xuICAgICAgICB2YXIgbGFiZWwgPSBsaW5rLnF1ZXJ5U2VsZWN0b3IoJ3NwYW46bnRoLWNoaWxkKDIpJyksIG1hcmsgPSBsaW5rLnF1ZXJ5U2VsZWN0b3IoJy5uYXYtaWNvbicpO1xuICAgICAgICBpZiAobWFyaykgeyBtYXJrLmlubmVySFRNTCA9IGljb24oc3ltYm9sc1tsYWJlbCA/IGxhYmVsLnRleHRDb250ZW50LnRyaW0oKSA6ICcnXSB8fCAnZmlsZScpOyBtYXJrLnNldEF0dHJpYnV0ZSgnYXJpYS1oaWRkZW4nLCAndHJ1ZScpOyB9XG4gICAgfSk7XG4gICAgLy8gUmltdW92aWFtbyBzb2xvIGkgY29udGVuaXRvcmk6IHJpdXNhcmUgaSBub2RpIGNvbnNlcnZhIGJhZGdlIGVkIGV2ZW50aSBkZWwgY2FycmVsbG8uXG4gICAgbmF2LnJlcGxhY2VDaGlsZHJlbigpOyBuYXYuY2xhc3NMaXN0LmFkZCgnY3VzdG9tZXItbmF2aWdhdGlvbicpOyBuYXYuc2V0QXR0cmlidXRlKCdhcmlhLWxhYmVsJywgJ05hdmlnYXppb25lIGNvbnRvJyk7XG4gICAgdmFyIHNlYXJjaCA9IGRvY3VtZW50LmNyZWF0ZUVsZW1lbnQoJ2xhYmVsJyk7IHNlYXJjaC5jbGFzc05hbWUgPSAnY3VzdG9tZXItbmF2LXNlYXJjaCc7XG4gICAgc2VhcmNoLmlubmVySFRNTCA9IGljb24oJ3NlYXJjaCcpICsgJzxpbnB1dCB0eXBlPVwic2VhcmNoXCIgYXJpYS1sYWJlbD1cIkNlcmNhIG5lbCBtZW51IGRlbCBjb250b1wiIHBsYWNlaG9sZGVyPVwiQ2VyY2EgbmVsIG1lbnXigKZcIiBhdXRvY29tcGxldGU9XCJvZmZcIj4nOyBuYXYuYmVmb3JlKHNlYXJjaCk7XG4gICAgdmFyIGVtcHR5ID0gZG9jdW1lbnQuY3JlYXRlRWxlbWVudCgncCcpOyBlbXB0eS5jbGFzc05hbWUgPSAnY3VzdG9tZXItbmF2LWVtcHR5JzsgZW1wdHkudGV4dENvbnRlbnQgPSAnTmVzc3VuYSB2b2NlIHRyb3ZhdGEuJzsgZW1wdHkuaGlkZGVuID0gdHJ1ZTsgZW1wdHkuc2V0QXR0cmlidXRlKCdyb2xlJywgJ3N0YXR1cycpOyBuYXYuYWZ0ZXIoZW1wdHkpO1xuICAgIHZhciBzdGF0ZSA9IHt9O1xuICAgIHRyeSB7IHZhciBwYXJzZWQgPSBKU09OLnBhcnNlKGxvY2FsU3RvcmFnZS5nZXRJdGVtKCdrbS1jdXN0b21lci1uYXZpZ2F0aW9uLXYyJykgfHwgJ3t9Jyk7IGlmIChwYXJzZWQgJiYgdHlwZW9mIHBhcnNlZCA9PT0gJ29iamVjdCcgJiYgIUFycmF5LmlzQXJyYXkocGFyc2VkKSkgc3RhdGUgPSBwYXJzZWQ7IH0gY2F0Y2ggKGUpIHt9XG4gICAgdmFyIHBhbmVscyA9IFtdLCBuZXh0SWQgPSAwO1xuICAgIGZ1bmN0aW9uIHNlY3Rpb24odGl0bGUpIHtcbiAgICAgICAgdmFyIGJveCA9IGRvY3VtZW50LmNyZWF0ZUVsZW1lbnQoJ3NlY3Rpb24nKTsgYm94LmNsYXNzTmFtZSA9ICdjdXN0b21lci1uYXYtc2VjdGlvbic7XG4gICAgICAgIHZhciBoZWFkaW5nID0gZG9jdW1lbnQuY3JlYXRlRWxlbWVudCgnaDInKTsgaGVhZGluZy5jbGFzc05hbWUgPSAnY3VzdG9tZXItbmF2LWhlYWRpbmcnOyBoZWFkaW5nLnRleHRDb250ZW50ID0gdGl0bGU7XG4gICAgICAgIHZhciBpdGVtcyA9IGRvY3VtZW50LmNyZWF0ZUVsZW1lbnQoJ2RpdicpOyBpdGVtcy5jbGFzc05hbWUgPSAnY3VzdG9tZXItbmF2LWl0ZW1zJztcbiAgICAgICAgYm94LmFwcGVuZENoaWxkKGhlYWRpbmcpOyBib3guYXBwZW5kQ2hpbGQoaXRlbXMpOyBuYXYuYXBwZW5kQ2hpbGQoYm94KTsgcmV0dXJuIGl0ZW1zO1xuICAgIH1cbiAgICBmdW5jdGlvbiB0YWtlKHRlc3QpIHsgcmV0dXJuIGVudHJpZXMuZmlsdGVyKGZ1bmN0aW9uIChlKSB7IHJldHVybiAhZS51c2VkICYmIHRlc3QoZSk7IH0pOyB9XG4gICAgZnVuY3Rpb24gYXBwZW5kKGl0ZW1zLCBsaXN0KSB7IGxpc3QuZm9yRWFjaChmdW5jdGlvbiAoZSkgeyB2YXIgYm94ID0gZG9jdW1lbnQuY3JlYXRlRWxlbWVudCgnZGl2Jyk7IGJveC5jbGFzc05hbWUgPSAnY3VzdG9tZXItbmF2LXVuaXQnOyBib3guYXBwZW5kQ2hpbGQoZS5saW5rKTsgaXRlbXMuYXBwZW5kQ2hpbGQoYm94KTsgZS51c2VkID0gdHJ1ZTsgfSk7IH1cbiAgICBmdW5jdGlvbiBncm91cChpdGVtcywgdGl0bGUsIHN5bWJvbCwgbGlzdCwga2V5KSB7XG4gICAgICAgIGlmICghbGlzdC5sZW5ndGgpIHJldHVybjtcbiAgICAgICAgdmFyIGJveCA9IGRvY3VtZW50LmNyZWF0ZUVsZW1lbnQoJ2RpdicpOyBib3guY2xhc3NOYW1lID0gJ2N1c3RvbWVyLW5hdi11bml0JztcbiAgICAgICAgdmFyIGJ1dHRvbiA9IGRvY3VtZW50LmNyZWF0ZUVsZW1lbnQoJ2J1dHRvbicpOyBidXR0b24uY2xhc3NOYW1lID0gJ3NpZGViYXItbGluayBjdXN0b21lci1uYXYtdHJpZ2dlcic7IGJ1dHRvbi50eXBlID0gJ2J1dHRvbic7XG4gICAgICAgIGJ1dHRvbi5pbm5lckhUTUwgPSAnPHNwYW4gY2xhc3M9XCJuYXYtaWNvblwiPicgKyBpY29uKHN5bWJvbCkgKyAnPC9zcGFuPjxzcGFuPjwvc3Bhbj4nICsgaWNvbignY2hldnJvbicpOyBidXR0b24ucXVlcnlTZWxlY3Rvcignc3BhbjpudGgtY2hpbGQoMiknKS50ZXh0Q29udGVudCA9IHRpdGxlO1xuICAgICAgICB2YXIgY2hpbGRyZW4gPSBkb2N1bWVudC5jcmVhdGVFbGVtZW50KCdkaXYnKTsgY2hpbGRyZW4uY2xhc3NOYW1lID0gJ2N1c3RvbWVyLW5hdi1jaGlsZHJlbic7IGNoaWxkcmVuLmlkID0gJ2N1c3RvbWVyLW5hdi1wYW5lbC0nICsgKCsrbmV4dElkKTtcbiAgICAgICAgbGlzdC5mb3JFYWNoKGZ1bmN0aW9uIChlKSB7IGNoaWxkcmVuLmFwcGVuZENoaWxkKGUubGluayk7IGUudXNlZCA9IHRydWU7IH0pO1xuICAgICAgICBib3guYXBwZW5kQ2hpbGQoYnV0dG9uKTsgYm94LmFwcGVuZENoaWxkKGNoaWxkcmVuKTsgaXRlbXMuYXBwZW5kQ2hpbGQoYm94KTtcbiAgICAgICAgYnV0dG9uLnNldEF0dHJpYnV0ZSgnYXJpYS1jb250cm9scycsIGNoaWxkcmVuLmlkKTtcbiAgICAgICAgdmFyIHBhbmVsID0geyBib3g6Ym94LCBidXR0b246YnV0dG9uLCBjaGlsZHJlbjpjaGlsZHJlbiwga2V5OmtleSwgb3BlbjpzdGF0ZVtrZXldID09PSB0cnVlIH07XG4gICAgICAgIHBhbmVsLmRpc3BsYXkgPSBmdW5jdGlvbiAob3BlbikgeyBidXR0b24uc2V0QXR0cmlidXRlKCdhcmlhLWV4cGFuZGVkJywgU3RyaW5nKG9wZW4pKTsgY2hpbGRyZW4uaGlkZGVuID0gIW9wZW47IH07XG4gICAgICAgIHBhbmVsLmRpc3BsYXkocGFuZWwub3Blbik7IHBhbmVscy5wdXNoKHBhbmVsKTtcbiAgICAgICAgYnV0dG9uLmFkZEV2ZW50TGlzdGVuZXIoJ2NsaWNrJywgZnVuY3Rpb24gKCkge1xuICAgICAgICAgICAgaWYgKGRvY3VtZW50LmRvY3VtZW50RWxlbWVudC5jbGFzc0xpc3QuY29udGFpbnMoJ25hdi1yYWlsJykgJiYgd2luZG93Lm1hdGNoTWVkaWEoJyhtaW4td2lkdGg6IDc2OXB4KScpLm1hdGNoZXMpIHsgdG9nZ2xlTmF2UmFpbChmYWxzZSk7IHBhbmVsLm9wZW4gPSB0cnVlOyB9XG4gICAgICAgICAgICBlbHNlIHsgcGFuZWwub3BlbiA9ICFwYW5lbC5vcGVuOyB9XG4gICAgICAgICAgICBwYW5lbC5kaXNwbGF5KHBhbmVsLm9wZW4pOyBzdGF0ZVtrZXldID0gcGFuZWwub3BlbjtcbiAgICAgICAgICAgIHRyeSB7IGxvY2FsU3RvcmFnZS5zZXRJdGVtKCdrbS1jdXN0b21lci1uYXZpZ2F0aW9uLXYyJywgSlNPTi5zdHJpbmdpZnkoc3RhdGUpKTsgfSBjYXRjaCAoZSkge31cbiAgICAgICAgfSk7XG4gICAgfVxuICAgIGFwcGVuZChzZWN0aW9uKCdJbCBtaW8gY29udG8nKSwgdGFrZShmdW5jdGlvbiAoZSkgeyByZXR1cm4gZS5ncm91cCA9PT0gJ2NvbnRvJzsgfSkpO1xuICAgIHZhciBwYXltZW50cyA9IHNlY3Rpb24oJ1BhZ2FtZW50aScpO1xuICAgIGFwcGVuZChwYXltZW50cywgdGFrZShmdW5jdGlvbiAoZSkgeyByZXR1cm4gZS5uYW1lID09PSAnSW52aWEgS1knOyB9KSk7XG4gICAgZ3JvdXAocGF5bWVudHMsICdSaWNldmkgS1knLCAnZG93bicsIHRha2UoZnVuY3Rpb24gKGUpIHsgcmV0dXJuIGUuZ3JvdXAgPT09ICdpbmNhc3NhJzsgfSksICdyaWNldmknKTtcbiAgICBncm91cChwYXltZW50cywgJ0FsdHJpIHBhZ2FtZW50aScsICd0cmFuc2ZlcicsIHRha2UoZnVuY3Rpb24gKGUpIHsgcmV0dXJuIGUuZ3JvdXAgPT09ICdwYWdhJzsgfSksICdwYWdhbWVudGknKTtcbiAgICBhcHBlbmQoc2VjdGlvbignQ2FydGUgZSBjb250bycpLCB0YWtlKGZ1bmN0aW9uIChlKSB7IHJldHVybiBlLmdyb3VwID09PSAnY2FydGUnOyB9KSk7XG4gICAgdmFyIGNpcmN1aXQgPSBzZWN0aW9uKCdDaXJjdWl0bycpO1xuICAgIGFwcGVuZChjaXJjdWl0LCB0YWtlKGZ1bmN0aW9uIChlKSB7IHJldHVybiBbJ1Nob3AnLCdDYXJyZWxsbycsJ0kgbWllaSBvcmRpbmknXS5pbmNsdWRlcyhlLm5hbWUpOyB9KSk7XG4gICAgZ3JvdXAoY2lyY3VpdCwgJ0lsIG1pbyBuZWdvemlvJywgJ3N0b3JlJywgdGFrZShmdW5jdGlvbiAoZSkgeyByZXR1cm4gWydPcmRpbmkgcmljZXZ1dGknLCdJbCBtaW8gcGlhbm8nXS5pbmNsdWRlcyhlLm5hbWUpOyB9KSwgJ25lZ296aW8nKTtcbiAgICBncm91cChjaXJjdWl0LCAnQXppZW5kZSBlIG9wcG9ydHVuaXTDoCcsICdidWlsZGluZycsIHRha2UoZnVuY3Rpb24gKGUpIHsgcmV0dXJuIGUuZ3JvdXAgPT09ICdjaXJjdWl0byc7IH0pLCAnY2lyY3VpdG8nKTtcbiAgICB2YXIgdG9vbHMgPSBzZWN0aW9uKCdTdHJ1bWVudGkgZSBhc3Npc3RlbnphJyk7XG4gICAgYXBwZW5kKHRvb2xzLCB0YWtlKGZ1bmN0aW9uIChlKSB7IHJldHVybiBbJ1JlcG9ydCcsJ0Fzc2lzdGVuemEnLCdMYXZvcmEgY29uIG5vaSddLmluY2x1ZGVzKGUubmFtZSk7IH0pKTtcbiAgICBncm91cCh0b29scywgJ0FyZWEgYWdlbnRpJywgJ3VzZXJzJywgdGFrZShmdW5jdGlvbiAoZSkgeyByZXR1cm4gZS5ncm91cCA9PT0gJ3N0cnVtZW50aScgJiYgL1xcL2FnZW50aT9cXC98XFwvbWxtKD86XFwvfCQpLy50ZXN0KHBhdGgoZS5saW5rLmhyZWYpKTsgfSksICdhZ2VudGknKTtcbiAgICBncm91cCh0b29scywgJ0FsdHJpIHN0cnVtZW50aScsICdmaWxlJywgdGFrZShmdW5jdGlvbiAoZSkgeyByZXR1cm4gZS5ncm91cCA9PT0gJ3N0cnVtZW50aSc7IH0pLCAnc3RydW1lbnRpJyk7XG4gICAgdmFyIHJlbWFpbmluZyA9IHRha2UoZnVuY3Rpb24gKCkgeyByZXR1cm4gdHJ1ZTsgfSk7IGlmIChyZW1haW5pbmcubGVuZ3RoKSBhcHBlbmQoc2VjdGlvbignQWx0cmUgZnVuemlvbmknKSwgcmVtYWluaW5nKTtcbiAgICBuYXYucXVlcnlTZWxlY3RvckFsbCgnLmN1c3RvbWVyLW5hdi1zZWN0aW9uJykuZm9yRWFjaChmdW5jdGlvbiAocykgeyBpZiAoIXMucXVlcnlTZWxlY3RvcignLmN1c3RvbWVyLW5hdi11bml0JykpIHMucmVtb3ZlKCk7IH0pO1xuXG4gICAgdmFyIGFsbFNpZGViYXJMaW5rcyA9IEFycmF5LmZyb20oZG9jdW1lbnQucXVlcnlTZWxlY3RvckFsbCgnLnNpZGViYXIgYS5zaWRlYmFyLWxpbmsnKSk7XG4gICAgdmFyIGV4YWN0ID0gYWxsU2lkZWJhckxpbmtzLmZpbHRlcihmdW5jdGlvbiAoYSkgeyByZXR1cm4gcGF0aChhLmhyZWYpID09PSBwYXRoKGxvY2F0aW9uLmhyZWYpOyB9KTtcbiAgICB2YXIgYWN0aXZlID0gZXhhY3RbZXhhY3QubGVuZ3RoIC0gMV0gfHwgYWxsU2lkZWJhckxpbmtzLmZpbHRlcihmdW5jdGlvbiAoYSkgeyByZXR1cm4gYS5jbGFzc0xpc3QuY29udGFpbnMoJ2FjdGl2ZScpOyB9KS5wb3AoKTtcbiAgICBhbGxTaWRlYmFyTGlua3MuZm9yRWFjaChmdW5jdGlvbiAoYSkgeyBhLmNsYXNzTGlzdC50b2dnbGUoJ2FjdGl2ZScsIGEgPT09IGFjdGl2ZSk7IGEucmVtb3ZlQXR0cmlidXRlKCdhcmlhLWN1cnJlbnQnKTsgfSk7XG4gICAgaWYgKGFjdGl2ZSkge1xuICAgICAgICBhY3RpdmUuc2V0QXR0cmlidXRlKCdhcmlhLWN1cnJlbnQnLCAncGFnZScpO1xuICAgICAgICBwYW5lbHMuZm9yRWFjaChmdW5jdGlvbiAocCkgeyBpZiAocC5jaGlsZHJlbi5jb250YWlucyhhY3RpdmUpKSB7IHAub3BlbiA9IHRydWU7IHAuZGlzcGxheSh0cnVlKTsgcC5ib3guY2xhc3NMaXN0LmFkZCgnY29udGFpbnMtY3VycmVudCcpOyB9IH0pO1xuICAgIH1cbiAgICBzZWFyY2gucXVlcnlTZWxlY3RvcignaW5wdXQnKS5hZGRFdmVudExpc3RlbmVyKCdpbnB1dCcsIGZ1bmN0aW9uIChldmVudCkge1xuICAgICAgICB2YXIgcXVlcnkgPSBub3JtYWxpemUoZXZlbnQudGFyZ2V0LnZhbHVlKTtcbiAgICAgICAgZW50cmllcy5mb3JFYWNoKGZ1bmN0aW9uIChlKSB7IGUubGluay5oaWRkZW4gPSBxdWVyeSAhPT0gJycgJiYgIW5vcm1hbGl6ZShlLmxpbmsudGV4dENvbnRlbnQpLmluY2x1ZGVzKHF1ZXJ5KTsgfSk7XG4gICAgICAgIHBhbmVscy5mb3JFYWNoKGZ1bmN0aW9uIChwKSB7XG4gICAgICAgICAgICB2YXIgcGFyZW50TWF0Y2hlcyA9IG5vcm1hbGl6ZShwLmJ1dHRvbi50ZXh0Q29udGVudCkuaW5jbHVkZXMocXVlcnkpO1xuICAgICAgICAgICAgaWYgKHF1ZXJ5ICYmIHBhcmVudE1hdGNoZXMpIHAuY2hpbGRyZW4ucXVlcnlTZWxlY3RvckFsbCgnYScpLmZvckVhY2goZnVuY3Rpb24gKGEpIHsgYS5oaWRkZW4gPSBmYWxzZTsgfSk7XG4gICAgICAgICAgICB2YXIgbWF0Y2hlcyA9IEFycmF5LmZyb20ocC5jaGlsZHJlbi5xdWVyeVNlbGVjdG9yQWxsKCdhJykpLnNvbWUoZnVuY3Rpb24gKGEpIHsgcmV0dXJuICFhLmhpZGRlbjsgfSk7XG4gICAgICAgICAgICBwLmRpc3BsYXkocXVlcnkgPyBtYXRjaGVzIDogcC5vcGVuKTtcbiAgICAgICAgfSk7XG4gICAgICAgIG5hdi5xdWVyeVNlbGVjdG9yQWxsKCcuY3VzdG9tZXItbmF2LXVuaXQnKS5mb3JFYWNoKGZ1bmN0aW9uICh1KSB7IHUuaGlkZGVuID0gIUFycmF5LmZyb20odS5xdWVyeVNlbGVjdG9yQWxsKCdhJykpLnNvbWUoZnVuY3Rpb24gKGEpIHsgcmV0dXJuICFhLmhpZGRlbjsgfSk7IH0pO1xuICAgICAgICB2YXIgYW55ID0gZmFsc2U7XG4gICAgICAgIG5hdi5xdWVyeVNlbGVjdG9yQWxsKCcuY3VzdG9tZXItbmF2LXNlY3Rpb24nKS5mb3JFYWNoKGZ1bmN0aW9uIChzKSB7IHMuaGlkZGVuID0gIUFycmF5LmZyb20ocy5xdWVyeVNlbGVjdG9yQWxsKCcuY3VzdG9tZXItbmF2LXVuaXQnKSkuc29tZShmdW5jdGlvbiAodSkgeyByZXR1cm4gIXUuaGlkZGVuOyB9KTsgaWYgKCFzLmhpZGRlbikgYW55ID0gdHJ1ZTsgfSk7XG4gICAgICAgIGVtcHR5LmhpZGRlbiA9IGFueTtcbiAgICB9KTtcbiAgICBsYWJlbE5hdkljb25zKGRvY3VtZW50LmRvY3VtZW50RWxlbWVudC5jbGFzc0xpc3QuY29udGFpbnMoJ25hdi1yYWlsJykpO1xufSkoKTtcbiJ9fQ==';

function km_customer_sidebar_h(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function km_customer_sidebar_lf(string $text): string { return str_replace("\r\n", "\n", $text); }

/** Controllo conservativo: nessun blocco assente/ambiguo viene forzato. */
function km_customer_sidebar_patch(string $source, array $hunks): string
{
    $windows = str_contains($source, "\r\n");
    $result = km_customer_sidebar_lf($source);
    foreach ($hunks as $hunk) {
        [$before, $after] = $hunk;
        $count = substr_count($result, $before);
        $already = substr_count($result, $after);
        if ($already === 1 && !str_contains(str_replace($after, '', $result), $before)) {
            continue; // Già applicato: idempotente anche dopo git pull.
        } elseif ($count === 1 && $already === 0) {
            $result = str_replace($before, $after, $result);
        } else {
            throw new RuntimeException('Il layout contiene modifiche incompatibili o un blocco ambiguo. Nessun aggiornamento forzato.');
        }
    }
    return $windows ? str_replace("\n", "\r\n", $result) : $result;
}

function km_customer_sidebar_payload(): array
{
    $json = base64_decode(KM_CUSTOMER_SIDEBAR_PAYLOAD, true);
    if ($json === false) throw new RuntimeException('Pacchetto non valido.');
    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

function km_customer_sidebar_root(string $candidate): string
{
    $root = realpath($candidate);
    if ($root === false || !is_file($root.'/artisan') || !is_file($root.'/bootstrap/app.php') || !is_dir($root.'/resources/views')) {
        throw new RuntimeException('Cartella Laravel non valida. Inserire il percorso assoluto dell’applicazione.');
    }
    return $root;
}

function km_customer_sidebar_find_root(): string
{
    $candidates = [__DIR__, dirname(__DIR__), __DIR__.'/../kmoney-app'];
    // cPanel può tenere Laravel fuori da public_html: seguiamo index.php.
    $index = is_file(__DIR__.'/index.php') ? (string) file_get_contents(__DIR__.'/index.php') : '';
    if (preg_match_all('~__DIR__\s*\.\s*[\'"]([^\'"]+)/(?:vendor/autoload|bootstrap/app)\.php[\'"]~', $index, $matches)) {
        foreach ($matches[1] as $path) $candidates[] = __DIR__.$path;
    }
    foreach ($candidates as $candidate) {
        try { return km_customer_sidebar_root($candidate); } catch (RuntimeException) {}
    }
    return '';
}

function km_customer_sidebar_plan(string $root): array
{
    $rows = [];
    foreach (km_customer_sidebar_payload() as $relative => $spec) {
        // Il pacchetto contiene solo tre viste note: nessun percorso arbitrario.
        if (!in_array($relative, ['resources/views/layouts/portal.blade.php', 'resources/views/partials/customer-navigation-styles.blade.php', 'resources/views/partials/customer-navigation-script.blade.php'], true)) {
            throw new RuntimeException('Percorso inatteso nel pacchetto.');
        }
        $target = $root.'/'.$relative;
        if (is_link($target) || realpath(dirname($target)) !== realpath($root.'/'.dirname($relative))) {
            throw new RuntimeException('Percorso non sicuro: '.$relative);
        }
        $parent = realpath(dirname($target));
        if ($parent === false || !str_starts_with($parent.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('La destinazione esce dalla cartella applicazione.');
        }
        $old = is_file($target) ? file_get_contents($target) : null;
        if ($old === false) throw new RuntimeException('File non leggibile: '.$relative);
        if ($spec['mode'] === 'patch') {
            if ($old === null) throw new RuntimeException('Layout mancante.');
            $new = km_customer_sidebar_patch($old, $spec['hunks']);
        } else {
            $new = $spec['content'];
            if ($old !== null && km_customer_sidebar_lf($old) !== $new) {
                throw new RuntimeException('La vista '.$relative.' esiste già con modifiche diverse. Mi fermo senza sovrascriverla.');
            }
            if ($old !== null) $new = $old;
        }
        $rows[$relative] = ['before'=>$old, 'after'=>$new, 'changed'=>$old !== $new];
    }
    return $rows;
}

function km_customer_sidebar_write(string $path, string $content): void
{
    $temporary = tempnam(dirname($path), '.sidebar-');
    if ($temporary === false) throw new RuntimeException('Impossibile creare il file temporaneo.');
    try {
        if (file_put_contents($temporary, $content, LOCK_EX) !== strlen($content)) throw new RuntimeException('Scrittura incompleta.');
        $mode = is_file($path) ? (fileperms($path) & 0777) : 0644;
        if (!chmod($temporary, $mode)) throw new RuntimeException('Permessi non impostabili.');
        if (!rename($temporary, $path)) throw new RuntimeException('Sostituzione non riuscita.');
        if (function_exists('opcache_invalidate')) opcache_invalidate($path, true);
    } finally { if (is_file($temporary)) unlink($temporary); }
}

function km_customer_sidebar_boot(string $root): void
{
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

function km_customer_sidebar_clear_views(): void
{
    if (Illuminate\Support\Facades\Artisan::call('view:clear') !== 0) throw new RuntimeException('Impossibile svuotare la cache delle viste.');
}

/** Prima verifica TUTTI i file; non cancella modifiche successive di altre chat. */
function km_customer_sidebar_restore(string $root, array $manifest): void
{
    foreach ($manifest as $relative => $row) {
        $current = is_file($root.'/'.$relative) ? file_get_contents($root.'/'.$relative) : null;
        if ($current !== $row['after'] && $current !== $row['before']) {
            throw new RuntimeException('Ripristino fermato: '.$relative.' è stato modificato dopo il rilascio. Il backup resta disponibile.');
        }
    }
    foreach (array_reverse($manifest, true) as $relative => $row) {
        if ($row['before'] === null) {
            if (is_file($root.'/'.$relative) && !unlink($root.'/'.$relative)) throw new RuntimeException('Rimozione non riuscita: '.$relative);
        } else { km_customer_sidebar_write($root.'/'.$relative, $row['before']); }
    }
}

function km_customer_sidebar_apply(string $root, string $private): string
{
    $rows = array_filter(km_customer_sidebar_plan($root), fn ($row) => $row['changed']);
    if (!$rows) return 'Aggiornamento già presente: nessun file modificato.';
    km_customer_sidebar_boot($root); // Verifica che Laravel si avvii prima di cambiare i file.
    $backup = $private.'/'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    km_customer_sidebar_write($backup, json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    chmod($backup, 0600);
    $written = [];
    try {
        foreach ($rows as $relative => $row) {
            $target = $root.'/'.$relative;
            $current = is_file($target) ? file_get_contents($target) : null;
            if ($current !== $row['before']) throw new RuntimeException('Il file è cambiato durante l’aggiornamento: '.$relative);
            km_customer_sidebar_write($target, $row['after']); $written[$relative] = $row;
        }
        km_customer_sidebar_clear_views();
        // Compila soltanto le tre viste del rilascio, senza toccare altri lavori.
        foreach (array_keys(km_customer_sidebar_payload()) as $relative) app('blade.compiler')->compile($root.'/'.$relative);
        App\Models\AuditLog::create(['event'=>'portal.sidebar_updated','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'sidebar-utenti-2026-12-04','files'=>array_keys($rows)]]);
        km_customer_sidebar_write($private.'/latest', basename($backup));
    } catch (Throwable $error) {
        try { km_customer_sidebar_restore($root, $written); km_customer_sidebar_clear_views(); }
        catch (Throwable $rollback) { throw new RuntimeException('Aggiornamento interrotto. Ripristino da verificare: '.$rollback->getMessage().' Backup: '.$backup, 0, $error); }
        throw new RuntimeException('Aggiornamento annullato; file ripristinati. '.$error->getMessage(), 0, $error);
    }
    return 'Sidebar aggiornata. Backup: '.$backup.'. Accedi al portale e ricarica con Ctrl+F5.';
}

function km_customer_sidebar_rollback(string $root, string $private): string
{
    if (!is_file($private.'/latest')) throw new RuntimeException('Nessun backup da ripristinare per questo aggiornamento.');
    $name = trim((string) file_get_contents($private.'/latest'));
    if ($name !== basename($name) || !preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.json$/', $name)) throw new RuntimeException('Backup non valido.');
    $manifest = json_decode((string) file_get_contents($private.'/'.$name), true, 512, JSON_THROW_ON_ERROR);
    if (array_diff(array_keys($manifest), array_keys(km_customer_sidebar_payload()))) throw new RuntimeException('Percorso non ammesso nel backup.');
    km_customer_sidebar_boot($root);
    km_customer_sidebar_restore($root, $manifest); km_customer_sidebar_clear_views();
    App\Models\AuditLog::create(['event'=>'portal.sidebar_rolled_back','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'sidebar-utenti-2026-12-04']]);
    unlink($private.'/latest');
    return 'Ripristinata la sidebar precedente. Il backup è stato conservato.';
}

// Consente di verificare pianificazione e ripristino nei test senza eseguire il rilascio.
if (defined('KM_CUSTOMER_SIDEBAR_LIBRARY_ONLY')) return;

date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');
set_time_limit(120);
$cli = PHP_SAPI === 'cli';
$options = $cli ? getopt('', ['check','apply','rollback','root:','token:']) : [];
$token = (string) ($cli ? ($options['token'] ?? '') : ($_POST['token'] ?? $_GET['t'] ?? ''));
$authorized = $token !== '' && hash_equals(KM_CUSTOMER_SIDEBAR_KEY_HASH, hash('sha256', $token));
$action = $cli ? (isset($options['apply']) ? 'apply' : (isset($options['rollback']) ? 'rollback' : 'check')) : ($_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? 'check') : 'check');
if (!$cli) {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
if (!$authorized) {
    if ($cli) { fwrite(STDERR, "Chiave mancante o non valida.\n"); exit(1); }
    if ($token !== '') http_response_code(403);
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><title>Aggiornamento sidebar KMoney</title><h1>Aggiornamento sidebar utente</h1><form method="post"><label>Chiave di aggiornamento <input name="token" type="password" required autocomplete="off"></label><button>Controlla aggiornamento</button></form></html>';
    exit;
}
$rootInput = (string) ($cli ? ($options['root'] ?? km_customer_sidebar_find_root()) : ($_POST['root'] ?? km_customer_sidebar_find_root()));
$message = ''; $error = ''; $rows = []; $root = ''; $private = ''; $lock = null;
try {
    $root = km_customer_sidebar_root($rootInput);
    $private = $root.'/storage/app/private/sidebar-utenti-release';
    if (!$cli && $action !== 'check' && !hash_equals(hash_hmac('sha256', $root, $token), (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Conferma non valida. Riapri la pagina dello script.');
    if ($action === 'delete') {
        if (!unlink(__FILE__)) throw new RuntimeException('Rimozione non riuscita: elimina lo script dal File Manager.');
        echo 'Script eliminato. Il backup privato è stato conservato.'; exit;
    }
    if ($action === 'apply' || $action === 'rollback') {
        if (time() > strtotime(KM_CUSTOMER_SIDEBAR_EXPIRES) && $action === 'apply') throw new RuntimeException('Script scaduto. È ancora possibile ripristinare o eliminare il file.');
        if (!is_dir($private) && !mkdir($private, 0700, true)) throw new RuntimeException('Cartella backup non creabile.');
        $public = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if (!$cli && $public && str_starts_with(realpath($private).DIRECTORY_SEPARATOR, $public.DIRECTORY_SEPARATOR)) throw new RuntimeException('La cartella backup risulta pubblica. Correggi la document root prima di procedere.');
        $lock = fopen($private.'/release.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Un aggiornamento sidebar è già in corso.');
        $message = $action === 'apply' ? km_customer_sidebar_apply($root, $private) : km_customer_sidebar_rollback($root, $private);
    }
    $rows = km_customer_sidebar_plan($root);
} catch (Throwable $exception) { $error = $exception->getMessage(); }
finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
if ($cli) {
    echo $message."\n";
    foreach ($rows as $relative => $row) echo ($row['changed'] ? 'DA AGGIORNARE ' : 'GIÀ PRESENTE ').$relative."\n";
    if ($error) fwrite(STDERR, $error."\n");
    exit($error ? 1 : 0);
}
if ($error) http_response_code(409);
echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Aggiornamento sidebar KMoney</title><style>body{font:16px/1.5 system-ui;max-width:850px;margin:40px auto;padding:0 20px;color:#182b46;background:#f4f6fa}section{background:white;border:1px solid #d5deeb;border-radius:12px;padding:24px}button,input{font:inherit;padding:10px;max-width:100%;margin:5px 0}button{cursor:pointer}label{display:block}input[name=root]{width:100%}td{padding:10px;border-bottom:1px solid #d5deeb;overflow-wrap:anywhere}table{width:100%;table-layout:fixed}p{overflow-wrap:anywhere}.error{color:#a12727}.ok{color:#17643c}</style><section><h1>Nuova sidebar utente</h1><p>Tre viste del menu utente, nessuna migration. Permessi, collegamenti e pagine del portale restano invariati. Il layout viene aggiornato per blocchi: le altre modifiche vengono conservate.</p>';
if ($message) echo '<p class="ok">'.km_customer_sidebar_h($message).'</p>';
if ($error) echo '<p class="error">'.km_customer_sidebar_h($error).'</p>';
echo '<form method="post"><input type="hidden" name="token" value="'.km_customer_sidebar_h($token).'"><input type="hidden" name="csrf" value="'.km_customer_sidebar_h(hash_hmac('sha256', $root, $token)).'"><label>Cartella Laravel <input name="root" value="'.km_customer_sidebar_h($root ?: $rootInput).'" required></label><button name="action" value="check">Ricontrolla</button>';
if ($rows) {
    echo '<table><tr><th>File</th><th>Stato</th></tr>';
    foreach ($rows as $relative => $row) echo '<tr><td>'.km_customer_sidebar_h($relative).'</td><td>'.($row['changed'] ? 'Da aggiornare' : 'Già presente').'</td></tr>';
    echo '</table>';
    if (!$error && array_filter($rows, fn ($row) => $row['changed'])) echo '<button name="action" value="apply">Applica aggiornamento con backup</button>';
}
if ($private && is_file($private.'/latest')) echo '<button name="action" value="rollback">Ripristina sidebar precedente</button>';
if ($root) echo '<button name="action" value="delete">Elimina questo script</button>';
echo '</form><p>Dopo l’aggiornamento: apri il portale, ricarica con Ctrl+F5 e verifica la navigazione. Poi elimina lo script con il pulsante qui sopra.</p></section></html>';
