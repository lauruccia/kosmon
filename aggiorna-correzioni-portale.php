<?php
/**
 * KMoney — nuova correzioni portale (04/12/2026).
 * Caricare questo singolo file nella cartella pubblica del sito, aprirlo e
 * inserire la chiave fornita con il rilascio. GET controlla, POST applica.
 * Nessuna migration e nessun SQL. Non modifica saldi, permessi o rotte.
 * Backup privato, controllo dei conflitti, ripristino e rimozione dello script.
 */
declare(strict_types=1);

const KM_PORTAL_FIX_KEY_HASH = 'f47a4f185b10c646676e34398914d7293d915848b1a13e914947820beac842be';
const KM_PORTAL_FIX_EXPIRES = '2027-01-03T23:59:59+01:00';
const KM_PORTAL_FIX_PAYLOAD = 'eyJyZXNvdXJjZXMvdmlld3MvcG9ydGFsL2Rhc2hib2FyZC5ibGFkZS5waHAiOnsibW9kZSI6InBhdGNoIiwiaHVua3MiOltbIiAgICAgICAgICAgIDxkaXYgY2xhc3M9XCJia3BpX192YWx1ZVwiPnt7ICRreUNhcmRDb3VudCB9fTxzcGFuIGNsYXNzPVwiYmtwaV9fY3VycmVuY3lcIj5jYXJkPC9zcGFuPjwvZGl2PlxuICAgICAgICAgICAgPGRpdiBjbGFzcz1cImJrcGlfX25vdGVcIj5cbiAgICAgICAgICAgICAgICBAaWYoJGt5Q2FyZENvdW50ID4gMClcbiAgICAgICAgICAgICAgICAgICAgVG90YWxlOiA8c3Ryb25nPnt7IG51bWJlcl9mb3JtYXQoJGt5Q2FyZFRvdGFsS3ksIDAsICcsJywgJy4nKSB9fSBLWTwvc3Ryb25nPlxuICAgICAgICAgICAgICAgIEBlbHNlXG4gICAgICAgICAgICAgICAgICAgIDxhIGhyZWY9XCJ7eyByb3V0ZSgncG9ydGFsLmt5LWNhcmRzLmluZGV4JykgfX1cIj5SaWNhcmljYSBLWSDihpI8L2E+XG4gICAgICAgICAgICAgICAgQGVuZGlmXG4iLCIgICAgICAgICAgICA8ZGl2IGNsYXNzPVwiYmtwaV9fdmFsdWVcIj57eyAka3lDYXJkQ291bnQgfX08c3BhbiBjbGFzcz1cImJrcGlfX2N1cnJlbmN5XCI+Y2FyZDwvc3Bhbj48L2Rpdj5cbiAgICAgICAgICAgIDxkaXYgY2xhc3M9XCJia3BpX19ub3RlXCI+XG4gICAgICAgICAgICAgICAgQGlmKCRreUNhcmRDb3VudCA+IDApXG4gICAgICAgICAgICAgICAgICAgIFRvdGFsZTogPHN0cm9uZz57eyBreV9mb3JtYXQoJGt5Q2FyZFRvdGFsS3kpIH19IEtZPC9zdHJvbmc+XG4gICAgICAgICAgICAgICAgQGVsc2VcbiAgICAgICAgICAgICAgICAgICAgPGEgaHJlZj1cInt7IHJvdXRlKCdwb3J0YWwua3ktY2FyZHMuaW5kZXgnKSB9fVwiPlJpY2FyaWNhIEtZIOKGkjwvYT5cbiAgICAgICAgICAgICAgICBAZW5kaWZcbiJdXX0sImFwcC9IdHRwL0NvbnRyb2xsZXJzL0JhbGFuY2VBbGVydENvbnRyb2xsZXIucGhwIjp7Im1vZGUiOiJwYXRjaCIsImh1bmtzIjpbWyJuYW1lc3BhY2UgQXBwXFxIdHRwXFxDb250cm9sbGVycztcblxudXNlIEFwcFxcTW9kZWxzXFxBY2NvdW50O1xudXNlIEFwcFxcTW9kZWxzXFxCYWxhbmNlQWxlcnQ7XG51c2UgSWxsdW1pbmF0ZVxcSHR0cFxcUmVkaXJlY3RSZXNwb25zZTtcbnVzZSBJbGx1bWluYXRlXFxIdHRwXFxSZXF1ZXN0O1xudXNlIElsbHVtaW5hdGVcXFZpZXdcXFZpZXc7XG5cbmNsYXNzIEJhbGFuY2VBbGVydENvbnRyb2xsZXIgZXh0ZW5kcyBDb250cm9sbGVyXG4iLCJuYW1lc3BhY2UgQXBwXFxIdHRwXFxDb250cm9sbGVycztcblxudXNlIEFwcFxcTW9kZWxzXFxBY2NvdW50O1xudXNlIEFwcFxcTW9kZWxzXFxBdWRpdExvZztcbnVzZSBBcHBcXE1vZGVsc1xcQmFsYW5jZUFsZXJ0O1xudXNlIEFwcFxcU3VwcG9ydFxcUG9ydGFsQWNjb3VudENvbnRleHQ7XG51c2UgSWxsdW1pbmF0ZVxcSHR0cFxcUmVkaXJlY3RSZXNwb25zZTtcbnVzZSBJbGx1bWluYXRlXFxIdHRwXFxSZXF1ZXN0O1xudXNlIElsbHVtaW5hdGVcXFN1cHBvcnRcXEZhY2FkZXNcXERCO1xudXNlIElsbHVtaW5hdGVcXFZpZXdcXFZpZXc7XG5cbmNsYXNzIEJhbGFuY2VBbGVydENvbnRyb2xsZXIgZXh0ZW5kcyBDb250cm9sbGVyXG4iXSxbIiAgICAgICAgICAgICdhY3RpdmVOYXYnID0+ICdiYWxhbmNlLWFsZXJ0cycsXG4gICAgICAgICAgICAnYWxlcnRzJyAgICA9PiAkYWxlcnRzLFxuICAgICAgICAgICAgJ2FjY291bnQnICAgPT4gJGFjY291bnQsXG4gICAgICAgIF0pO1xuICAgIH1cblxuIiwiICAgICAgICAgICAgJ2FjdGl2ZU5hdicgPT4gJ2JhbGFuY2UtYWxlcnRzJyxcbiAgICAgICAgICAgICdhbGVydHMnICAgID0+ICRhbGVydHMsXG4gICAgICAgICAgICAnYWNjb3VudCcgICA9PiAkYWNjb3VudCxcbiAgICAgICAgICAgICdjdXJyZW50QWNjb3VudCcgPT4gJGFjY291bnQsXG4gICAgICAgICAgICAnY3VycmVudFVzZXInID0+ICRyZXF1ZXN0LT51c2VyKCksXG4gICAgICAgIF0pO1xuICAgIH1cblxuIl0sWyIgICAgICAgICAgICByZXR1cm4gYmFjaygpLT53aXRoRXJyb3JzKFsndGhyZXNob2xkX2t5JyA9PiAnUHVvaSBjb25maWd1cmFyZSBhbCBtYXNzaW1vIDUgYXZ2aXNpIHBlciBjb250by4nXSk7XG4gICAgICAgIH1cblxuICAgICAgICBCYWxhbmNlQWxlcnQ6OmNyZWF0ZShbXG4gICAgICAgICAgICAnYWNjb3VudF9pZCcgICAgICAgPT4gJGFjY291bnQtPmlkLFxuICAgICAgICAgICAgJ3RocmVzaG9sZF9hbW91bnQnID0+IChpbnQpIHJvdW5kKChmbG9hdCkgJGRhdGFbJ3RocmVzaG9sZF9reSddICogMTAwKSxcbiAgICAgICAgICAgICdub3RpZnlfZW1haWwnICAgICA9PiAkcmVxdWVzdC0+Ym9vbGVhbignbm90aWZ5X2VtYWlsJywgdHJ1ZSksXG4gICAgICAgICAgICAnbm90aWZ5X2luYXBwJyAgICAgPT4gJHJlcXVlc3QtPmJvb2xlYW4oJ25vdGlmeV9pbmFwcCcsIHRydWUpLFxuICAgICAgICAgICAgJ2Nvb2xkb3duX2hvdXJzJyAgID0+IChpbnQpICgkZGF0YVsnY29vbGRvd25faG91cnMnXSA/PyAyNCksXG4gICAgICAgIF0pO1xuXG4gICAgICAgIHJldHVybiBiYWNrKCktPndpdGgoJ3BvcnRhbF9zdWNjZXNzJywgJ0F2dmlzbyBzYWxkbyBjcmVhdG8uIFJpY2V2ZXJhaSB1bmEgbm90aWZpY2EgcXVhbmRvIGlsIHNhbGRvIHNjZW5kZXJhXFwnIHNvdHRvIGxhIHNvZ2xpYS4nKTtcbiAgICB9XG4iLCIgICAgICAgICAgICByZXR1cm4gYmFjaygpLT53aXRoRXJyb3JzKFsndGhyZXNob2xkX2t5JyA9PiAnUHVvaSBjb25maWd1cmFyZSBhbCBtYXNzaW1vIDUgYXZ2aXNpIHBlciBjb250by4nXSk7XG4gICAgICAgIH1cblxuICAgICAgICBEQjo6dHJhbnNhY3Rpb24oZnVuY3Rpb24gKCkgdXNlICgkcmVxdWVzdCwgJGRhdGEsICRhY2NvdW50KTogdm9pZCB7XG4gICAgICAgICAgICAkYWxlcnQgPSBCYWxhbmNlQWxlcnQ6OmNyZWF0ZShbXG4gICAgICAgICAgICAgICAgJ2FjY291bnRfaWQnICAgICAgID0+ICRhY2NvdW50LT5pZCxcbiAgICAgICAgICAgICAgICAndGhyZXNob2xkX2Ftb3VudCcgPT4ga3lfdG9fY2VudHMoKHN0cmluZykgJGRhdGFbJ3RocmVzaG9sZF9reSddKSxcbiAgICAgICAgICAgICAgICAnbm90aWZ5X2VtYWlsJyAgICAgPT4gJHJlcXVlc3QtPmJvb2xlYW4oJ25vdGlmeV9lbWFpbCcsIHRydWUpLFxuICAgICAgICAgICAgICAgICdub3RpZnlfaW5hcHAnICAgICA9PiAkcmVxdWVzdC0+Ym9vbGVhbignbm90aWZ5X2luYXBwJywgdHJ1ZSksXG4gICAgICAgICAgICAgICAgJ2Nvb2xkb3duX2hvdXJzJyAgID0+IChpbnQpICgkZGF0YVsnY29vbGRvd25faG91cnMnXSA/PyAyNCksXG4gICAgICAgICAgICAgICAgJ2lzX2FjdGl2ZScgICAgICAgID0+IHRydWUsXG4gICAgICAgICAgICBdKTtcblxuICAgICAgICAgICAgJHRoaXMtPmF1ZGl0KCRyZXF1ZXN0LCAkYWxlcnQsICdiYWxhbmNlX2FsZXJ0LmNyZWF0ZWQnKTtcbiAgICAgICAgfSk7XG5cbiAgICAgICAgcmV0dXJuIGJhY2soKS0+d2l0aCgncG9ydGFsX3N1Y2Nlc3MnLCAnQXZ2aXNvIHNhbGRvIGNyZWF0by4gUmljZXZlcmFpIHVuYSBub3RpZmljYSBxdWFuZG8gaWwgc2FsZG8gc2NlbmRlcmFcXCcgc290dG8gbGEgc29nbGlhLicpO1xuICAgIH1cbiJdLFsiXG4gICAgICAgIGFib3J0X3VubGVzcygkYmFsYW5jZUFsZXJ0LT5hY2NvdW50X2lkID09PSAkYWNjb3VudC0+aWQsIDQwMyk7XG5cbiAgICAgICAgJGJhbGFuY2VBbGVydC0+dXBkYXRlKFsnaXNfYWN0aXZlJyA9PiAhICRiYWxhbmNlQWxlcnQtPmlzX2FjdGl2ZV0pO1xuXG4gICAgICAgICRtc2cgPSAkYmFsYW5jZUFsZXJ0LT5pc19hY3RpdmUgPyAnQXZ2aXNvIGF0dGl2YXRvLicgOiAnQXZ2aXNvIGRpc2F0dGl2YXRvLic7XG4gICAgICAgIHJldHVybiBiYWNrKCktPndpdGgoJ3BvcnRhbF9zdWNjZXNzJywgJG1zZyk7XG4iLCJcbiAgICAgICAgYWJvcnRfdW5sZXNzKCRiYWxhbmNlQWxlcnQtPmFjY291bnRfaWQgPT09ICRhY2NvdW50LT5pZCwgNDAzKTtcblxuICAgICAgICBEQjo6dHJhbnNhY3Rpb24oZnVuY3Rpb24gKCkgdXNlICgkcmVxdWVzdCwgJGJhbGFuY2VBbGVydCk6IHZvaWQge1xuICAgICAgICAgICAgJGJhbGFuY2VBbGVydC0+Zm9yY2VGaWxsKFsnaXNfYWN0aXZlJyA9PiAhICRiYWxhbmNlQWxlcnQtPmlzX2FjdGl2ZV0pLT5zYXZlKCk7XG4gICAgICAgICAgICAkdGhpcy0+YXVkaXQoJHJlcXVlc3QsICRiYWxhbmNlQWxlcnQsICdiYWxhbmNlX2FsZXJ0LnRvZ2dsZWQnKTtcbiAgICAgICAgfSk7XG5cbiAgICAgICAgJG1zZyA9ICRiYWxhbmNlQWxlcnQtPmlzX2FjdGl2ZSA/ICdBdnZpc28gYXR0aXZhdG8uJyA6ICdBdnZpc28gZGlzYXR0aXZhdG8uJztcbiAgICAgICAgcmV0dXJuIGJhY2soKS0+d2l0aCgncG9ydGFsX3N1Y2Nlc3MnLCAkbXNnKTtcbiJdLFsiXG4gICAgICAgIGFib3J0X3VubGVzcygkYmFsYW5jZUFsZXJ0LT5hY2NvdW50X2lkID09PSAkYWNjb3VudC0+aWQsIDQwMyk7XG5cbiAgICAgICAgJGJhbGFuY2VBbGVydC0+ZGVsZXRlKCk7XG5cbiAgICAgICAgcmV0dXJuIGJhY2soKS0+d2l0aCgncG9ydGFsX3N1Y2Nlc3MnLCAnQXZ2aXNvIGVsaW1pbmF0by4nKTtcbiAgICB9XG5cbiAgICBwcml2YXRlIGZ1bmN0aW9uIHJlc29sdmVBY2NvdW50KFJlcXVlc3QgJHJlcXVlc3QpOiBBY2NvdW50fFJlZGlyZWN0UmVzcG9uc2VcbiAgICB7XG4gICAgICAgICR1c2VyICAgID0gJHJlcXVlc3QtPnVzZXIoKTtcbiAgICAgICAgJGNvbXBhbnkgPSAkdXNlci0+Y29tcGFueTtcblxuICAgICAgICBpZiAoISAkY29tcGFueSkge1xuICAgICAgICAgICAgcmV0dXJuIHJlZGlyZWN0KCktPnJvdXRlKCdwb3J0YWwuZGFzaGJvYXJkJyk7XG4gICAgICAgIH1cblxuICAgICAgICAkYWNjb3VudCA9ICRjb21wYW55LT5tYWluQWNjb3VudCA/PyAkY29tcGFueS0+YWNjb3VudHMoKS0+Zmlyc3QoKTtcblxuICAgICAgICBpZiAoISAkYWNjb3VudCkge1xuICAgICAgICAgICAgcmV0dXJuIHJlZGlyZWN0KCktPnJvdXRlKCdwb3J0YWwuZGFzaGJvYXJkJyk7XG4iLCJcbiAgICAgICAgYWJvcnRfdW5sZXNzKCRiYWxhbmNlQWxlcnQtPmFjY291bnRfaWQgPT09ICRhY2NvdW50LT5pZCwgNDAzKTtcblxuICAgICAgICBEQjo6dHJhbnNhY3Rpb24oZnVuY3Rpb24gKCkgdXNlICgkcmVxdWVzdCwgJGJhbGFuY2VBbGVydCk6IHZvaWQge1xuICAgICAgICAgICAgJHRoaXMtPmF1ZGl0KCRyZXF1ZXN0LCAkYmFsYW5jZUFsZXJ0LCAnYmFsYW5jZV9hbGVydC5kZWxldGVkJyk7XG4gICAgICAgICAgICAkYmFsYW5jZUFsZXJ0LT5kZWxldGUoKTtcbiAgICAgICAgfSk7XG5cbiAgICAgICAgcmV0dXJuIGJhY2soKS0+d2l0aCgncG9ydGFsX3N1Y2Nlc3MnLCAnQXZ2aXNvIGVsaW1pbmF0by4nKTtcbiAgICB9XG5cbiAgICBwcml2YXRlIGZ1bmN0aW9uIHJlc29sdmVBY2NvdW50KFJlcXVlc3QgJHJlcXVlc3QpOiBBY2NvdW50fFJlZGlyZWN0UmVzcG9uc2VcbiAgICB7XG4gICAgICAgICRhY2NvdW50ID0gUG9ydGFsQWNjb3VudENvbnRleHQ6OnJlc29sdmUoJHJlcXVlc3QpO1xuXG4gICAgICAgIGlmICghICRhY2NvdW50KSB7XG4gICAgICAgICAgICByZXR1cm4gcmVkaXJlY3QoKS0+cm91dGUoJ3BvcnRhbC5kYXNoYm9hcmQnKTtcbiJdLFsiXG4gICAgICAgIHJldHVybiAkYWNjb3VudDtcbiAgICB9XG59XG4iLCJcbiAgICAgICAgcmV0dXJuICRhY2NvdW50O1xuICAgIH1cblxuICAgIHByaXZhdGUgZnVuY3Rpb24gYXVkaXQoUmVxdWVzdCAkcmVxdWVzdCwgQmFsYW5jZUFsZXJ0ICRhbGVydCwgc3RyaW5nICRldmVudCk6IHZvaWRcbiAgICB7XG4gICAgICAgIEF1ZGl0TG9nOjpjcmVhdGUoW1xuICAgICAgICAgICAgJ2FjdG9yX3VzZXJfaWQnID0+ICRyZXF1ZXN0LT51c2VyKCktPmlkLFxuICAgICAgICAgICAgJ2V2ZW50JyA9PiAkZXZlbnQsXG4gICAgICAgICAgICAnYXVkaXRhYmxlX3R5cGUnID0+IEJhbGFuY2VBbGVydDo6Y2xhc3MsXG4gICAgICAgICAgICAnYXVkaXRhYmxlX2lkJyA9PiAkYWxlcnQtPmlkLFxuICAgICAgICAgICAgJ2lwX2FkZHJlc3MnID0+ICRyZXF1ZXN0LT5pcCgpLFxuICAgICAgICAgICAgJ2NvbnRleHQnID0+IFtcbiAgICAgICAgICAgICAgICAnYWNjb3VudF9pZCcgPT4gJGFsZXJ0LT5hY2NvdW50X2lkLFxuICAgICAgICAgICAgICAgICd0aHJlc2hvbGRfYW1vdW50JyA9PiAkYWxlcnQtPnRocmVzaG9sZF9hbW91bnQsXG4gICAgICAgICAgICAgICAgJ2lzX2FjdGl2ZScgPT4gKGJvb2wpICRhbGVydC0+aXNfYWN0aXZlLFxuICAgICAgICAgICAgXSxcbiAgICAgICAgXSk7XG4gICAgfVxufVxuIl1dfSwiYXBwL0h0dHAvQ29udHJvbGxlcnMvVHdvRmFjdG9yQ29udHJvbGxlci5waHAiOnsibW9kZSI6InBhdGNoIiwiaHVua3MiOltbIiAgICAgICAgICAgID8gY291bnQoJHVzZXItPnR3b19mYWN0b3JfcmVjb3ZlcnlfY29kZXMgPz8gW10pXG4gICAgICAgICAgICA6IDA7XG5cbiAgICAgICAgcmV0dXJuIHZpZXcoJ3BvcnRhbC5zZWN1cml0eScsIGNvbXBhY3QoJ2VuYWJsZWQnLCAncGVuZGluZ1NlY3JldCcsICdxclVyaScsICdyZWNvdmVyeUNvZGVzQ291bnQnKSk7XG4gICAgfVxuXG4gICAgLyoqXG4iLCIgICAgICAgICAgICA/IGNvdW50KCR1c2VyLT50d29fZmFjdG9yX3JlY292ZXJ5X2NvZGVzID8/IFtdKVxuICAgICAgICAgICAgOiAwO1xuXG4gICAgICAgIHJldHVybiB2aWV3KCdwb3J0YWwuc2VjdXJpdHknLCBhcnJheV9tZXJnZShcbiAgICAgICAgICAgIGNvbXBhY3QoJ2VuYWJsZWQnLCAncGVuZGluZ1NlY3JldCcsICdxclVyaScsICdyZWNvdmVyeUNvZGVzQ291bnQnKSxcbiAgICAgICAgICAgIFtcbiAgICAgICAgICAgICAgICAncGFnZVRpdGxlJyA9PiAnU2ljdXJlenphJyxcbiAgICAgICAgICAgICAgICAnYWN0aXZlTmF2JyA9PiAnc2VjdXJpdHknLFxuICAgICAgICAgICAgICAgICdjdXJyZW50VXNlcicgPT4gJHVzZXIsXG4gICAgICAgICAgICAgICAgJ2N1cnJlbnRBY2NvdW50JyA9PiBcXEFwcFxcU3VwcG9ydFxcUG9ydGFsQWNjb3VudENvbnRleHQ6OnJlc29sdmUoJHJlcXVlc3QpLFxuICAgICAgICAgICAgXSxcbiAgICAgICAgKSk7XG4gICAgfVxuXG4gICAgLyoqXG4iXV19LCJhcHAvU3VwcG9ydC9Qb3J0YWxBY2NvdW50Q29udGV4dC5waHAiOnsibW9kZSI6Im5ldyIsImNvbnRlbnQiOiI8P3BocFxuXG5uYW1lc3BhY2UgQXBwXFxTdXBwb3J0O1xuXG51c2UgQXBwXFxNb2RlbHNcXEFjY291bnQ7XG51c2UgSWxsdW1pbmF0ZVxcSHR0cFxcUmVxdWVzdDtcblxuLyoqIENvbnRvIGNvcnJlbnRlIHBlciBsZSBwYWdpbmUgYWNjZXNzb3JpZSBkZWwgcG9ydGFsZSwgY29uIGxlIHJlZ29sZSBkZWxsbyBzd2l0Y2hlci4gKi9cbmNsYXNzIFBvcnRhbEFjY291bnRDb250ZXh0XG57XG4gICAgcHVibGljIHN0YXRpYyBmdW5jdGlvbiByZXNvbHZlKFJlcXVlc3QgJHJlcXVlc3QpOiA/QWNjb3VudFxuICAgIHtcbiAgICAgICAgJHVzZXIgPSAkcmVxdWVzdC0+dXNlcigpO1xuICAgICAgICBpZiAoISAkdXNlcikge1xuICAgICAgICAgICAgcmV0dXJuIG51bGw7XG4gICAgICAgIH1cblxuICAgICAgICAkcXVlcnkgPSBmbiAoKSA9PiBBY2NvdW50OjpxdWVyeSgpXG4gICAgICAgICAgICAtPndpdGgoWydjb21wYW55JywgJ293bmVyVXNlcicsICdwYXJlbnRBY2NvdW50J10pXG4gICAgICAgICAgICAtPndoZXJlKCdzdGF0dXMnLCAnYWN0aXZlJyk7XG5cbiAgICAgICAgLy8gSWwgZGVsZWdhdG8gbGVnYWN5IHJpbWFuZSB2aW5jb2xhdG8gYWwgc290dG9jb250byBhc3NlZ25hdG8uXG4gICAgICAgIGlmICgkdXNlci0+bWFuYWdlZF9hY2NvdW50X2lkICE9PSBudWxsKSB7XG4gICAgICAgICAgICByZXR1cm4gJHF1ZXJ5KCktPmZpbmQoJHVzZXItPm1hbmFnZWRfYWNjb3VudF9pZCk7XG4gICAgICAgIH1cblxuICAgICAgICBpZiAoJGFjY291bnRJZCA9ICRyZXF1ZXN0LT5zZXNzaW9uKCktPmdldCgnYWN0aXZlX2FjY291bnRfaWQnKSkge1xuICAgICAgICAgICAgJGFjY291bnQgPSAkcXVlcnkoKS0+ZmluZCgkYWNjb3VudElkKTtcbiAgICAgICAgICAgIGlmICgkYWNjb3VudCAmJiAkdXNlci0+Y2FuT3BlcmF0ZU9uQWNjb3VudCgkYWNjb3VudCkpIHtcbiAgICAgICAgICAgICAgICByZXR1cm4gJGFjY291bnQ7XG4gICAgICAgICAgICB9XG5cbiAgICAgICAgICAgICRyZXF1ZXN0LT5zZXNzaW9uKCktPmZvcmdldCgnYWN0aXZlX2FjY291bnRfaWQnKTtcbiAgICAgICAgfVxuXG4gICAgICAgICRyb290ID0gJHF1ZXJ5KCktPndoZXJlTnVsbCgncGFyZW50X2FjY291bnRfaWQnKTtcbiAgICAgICAgaWYgKCR1c2VyLT5jb21wYW55X2lkICE9PSBudWxsKSB7XG4gICAgICAgICAgICAkcm9vdC0+d2hlcmUoJ2NvbXBhbnlfaWQnLCAkdXNlci0+Y29tcGFueV9pZCk7XG4gICAgICAgIH0gZWxzZSB7XG4gICAgICAgICAgICAkcm9vdC0+d2hlcmUoJ293bmVyX3VzZXJfaWQnLCAkdXNlci0+aWQpO1xuICAgICAgICB9XG5cbiAgICAgICAgcmV0dXJuICRyb290LT5vcmRlckJ5KCdpZCcpLT5maXJzdCgpO1xuICAgIH1cbn1cbiJ9fQ==';

function km_portal_fix_h(string $text): string { return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function km_portal_fix_lf(string $text): string { return str_replace("\r\n", "\n", $text); }

/** Controllo conservativo: nessun blocco assente/ambiguo viene forzato. */
function km_portal_fix_patch(string $source, array $hunks): string
{
    $windows = str_contains($source, "\r\n");
    $result = km_portal_fix_lf($source);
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

function km_portal_fix_payload(): array
{
    $json = base64_decode(KM_PORTAL_FIX_PAYLOAD, true);
    if ($json === false) throw new RuntimeException('Pacchetto non valido.');
    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

function km_portal_fix_root(string $candidate): string
{
    $root = realpath($candidate);
    if ($root === false || !is_file($root.'/artisan') || !is_file($root.'/bootstrap/app.php') || !is_dir($root.'/resources/views')) {
        throw new RuntimeException('Cartella Laravel non valida. Inserire il percorso assoluto dell’applicazione.');
    }
    return $root;
}

function km_portal_fix_find_root(): string
{
    $candidates = [__DIR__, dirname(__DIR__), __DIR__.'/../kmoney-app'];
    // cPanel può tenere Laravel fuori da public_html: seguiamo index.php.
    $index = is_file(__DIR__.'/index.php') ? (string) file_get_contents(__DIR__.'/index.php') : '';
    if (preg_match_all('~__DIR__\s*\.\s*[\'"]([^\'"]+)/(?:vendor/autoload|bootstrap/app)\.php[\'"]~', $index, $matches)) {
        foreach ($matches[1] as $path) $candidates[] = __DIR__.$path;
    }
    foreach ($candidates as $candidate) {
        try { return km_portal_fix_root($candidate); } catch (RuntimeException) {}
    }
    return '';
}

function km_portal_fix_plan(string $root): array
{
    $rows = [];
    foreach (km_portal_fix_payload() as $relative => $spec) {
        // Il pacchetto contiene solo quattro file noti: nessun percorso arbitrario.
        if (!in_array($relative, ['resources/views/portal/dashboard.blade.php','app/Http/Controllers/BalanceAlertController.php','app/Http/Controllers/TwoFactorController.php','app/Support/PortalAccountContext.php'], true)) {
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
            $new = km_portal_fix_patch($old, $spec['hunks']);
        } else {
            $new = $spec['content'];
            if ($old !== null && km_portal_fix_lf($old) !== $new) {
                throw new RuntimeException('La vista '.$relative.' esiste già con modifiche diverse. Mi fermo senza sovrascriverla.');
            }
            if ($old !== null) $new = $old;
        }
        if (str_ends_with($relative, '.php') && !str_ends_with($relative, '.blade.php')) {
            token_get_all($new, TOKEN_PARSE);
        }
        $rows[$relative] = ['before'=>$old, 'after'=>$new, 'changed'=>$old !== $new];
    }
    return $rows;
}

function km_portal_fix_write(string $path, string $content): void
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

function km_portal_fix_boot(string $root): void
{
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

function km_portal_fix_clear_views(): void
{
    if (Illuminate\Support\Facades\Artisan::call('view:clear') !== 0) throw new RuntimeException('Impossibile svuotare la cache delle viste.');
}

/** Prima verifica TUTTI i file; non cancella modifiche successive di altre chat. */
function km_portal_fix_restore(string $root, array $manifest): void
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
        } else { km_portal_fix_write($root.'/'.$relative, $row['before']); }
    }
}

function km_portal_fix_apply(string $root, string $private): string
{
    $rows = array_filter(km_portal_fix_plan($root), fn ($row) => $row['changed']);
    if (!$rows) return 'Aggiornamento già presente: nessun file modificato.';
    km_portal_fix_boot($root); // Verifica che Laravel si avvii prima di cambiare i file.
    $backup = $private.'/'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    km_portal_fix_write($backup, json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    chmod($backup, 0600);
    $written = [];
    try {
        foreach ($rows as $relative => $row) {
            $target = $root.'/'.$relative;
            $current = is_file($target) ? file_get_contents($target) : null;
            if ($current !== $row['before']) throw new RuntimeException('Il file è cambiato durante l’aggiornamento: '.$relative);
            km_portal_fix_write($target, $row['after']); $written[$relative] = $row;
        }
        km_portal_fix_clear_views();
        // Compila soltanto le viste Blade del rilascio, senza toccare altri lavori.
        foreach (array_keys(km_portal_fix_payload()) as $relative) {
            if (str_ends_with($relative, '.blade.php')) app('blade.compiler')->compile($root.'/'.$relative);
        }
        App\Models\AuditLog::create(['event'=>'portal.corrections_applied','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'correzioni-portale-2026-12-04','files'=>array_keys($rows)]]);
        km_portal_fix_write($private.'/latest', basename($backup));
    } catch (Throwable $error) {
        try { km_portal_fix_restore($root, $written); km_portal_fix_clear_views(); }
        catch (Throwable $rollback) { throw new RuntimeException('Aggiornamento interrotto. Ripristino da verificare: '.$rollback->getMessage().' Backup: '.$backup, 0, $error); }
        throw new RuntimeException('Aggiornamento annullato; file ripristinati. '.$error->getMessage(), 0, $error);
    }
    return 'Correzioni applicate. Backup: '.$backup.'. Accedi al portale e ricarica con Ctrl+F5.';
}

function km_portal_fix_rollback(string $root, string $private): string
{
    if (!is_file($private.'/latest')) throw new RuntimeException('Nessun backup da ripristinare per questo aggiornamento.');
    $name = trim((string) file_get_contents($private.'/latest'));
    if ($name !== basename($name) || !preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.json$/', $name)) throw new RuntimeException('Backup non valido.');
    $manifest = json_decode((string) file_get_contents($private.'/'.$name), true, 512, JSON_THROW_ON_ERROR);
    if (array_diff(array_keys($manifest), array_keys(km_portal_fix_payload()))) throw new RuntimeException('Percorso non ammesso nel backup.');
    km_portal_fix_boot($root);
    km_portal_fix_restore($root, $manifest); km_portal_fix_clear_views();
    App\Models\AuditLog::create(['event'=>'portal.corrections_rolled_back','ip_address'=>$_SERVER['REMOTE_ADDR'] ?? null,'context'=>['release'=>'correzioni-portale-2026-12-04']]);
    unlink($private.'/latest');
    return 'Ripristinata la versione precedente. Il backup è stato conservato.';
}

// Consente di verificare pianificazione e ripristino nei test senza eseguire il rilascio.
if (defined('KM_PORTAL_FIX_LIBRARY_ONLY')) return;

date_default_timezone_set('Europe/Rome');
ini_set('display_errors', '0');
set_time_limit(120);
$cli = PHP_SAPI === 'cli';
$options = $cli ? getopt('', ['check','apply','rollback','root:','token:']) : [];
$token = (string) ($cli ? ($options['token'] ?? '') : ($_POST['token'] ?? $_GET['t'] ?? ''));
$authorized = $token !== '' && hash_equals(KM_PORTAL_FIX_KEY_HASH, hash('sha256', $token));
$action = $cli ? (isset($options['apply']) ? 'apply' : (isset($options['rollback']) ? 'rollback' : 'check')) : ($_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? 'check') : 'check');
if (!$cli) {
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
if (!$authorized) {
    if ($cli) { fwrite(STDERR, "Chiave mancante o non valida.\n"); exit(1); }
    if ($token !== '') http_response_code(403);
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><title>Aggiornamento portale KMoney</title><h1>Aggiornamento correzioni portale</h1><form method="post"><label>Chiave di aggiornamento <input name="token" type="password" required autocomplete="off"></label><button>Controlla aggiornamento</button></form></html>';
    exit;
}
$rootInput = (string) ($cli ? ($options['root'] ?? km_portal_fix_find_root()) : ($_POST['root'] ?? km_portal_fix_find_root()));
$message = ''; $error = ''; $rows = []; $root = ''; $private = ''; $lock = null;
try {
    $root = km_portal_fix_root($rootInput);
    $private = $root.'/storage/app/private/correzioni-portale-release';
    if (!$cli && $action !== 'check' && !hash_equals(hash_hmac('sha256', $root, $token), (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Conferma non valida. Riapri la pagina dello script.');
    if ($action === 'delete') {
        if (!unlink(__FILE__)) throw new RuntimeException('Rimozione non riuscita: elimina lo script dal File Manager.');
        echo 'Script eliminato. Il backup privato è stato conservato.'; exit;
    }
    if ($action === 'apply' || $action === 'rollback') {
        if (time() > strtotime(KM_PORTAL_FIX_EXPIRES) && $action === 'apply') throw new RuntimeException('Script scaduto. È ancora possibile ripristinare o eliminare il file.');
        if (!is_dir($private) && !mkdir($private, 0700, true)) throw new RuntimeException('Cartella backup non creabile.');
        $public = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if (!$cli && $public && str_starts_with(realpath($private).DIRECTORY_SEPARATOR, $public.DIRECTORY_SEPARATOR)) throw new RuntimeException('La cartella backup risulta pubblica. Correggi la document root prima di procedere.');
        $lock = fopen($private.'/release.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Un aggiornamento aggiornamento è già in corso.');
        $message = $action === 'apply' ? km_portal_fix_apply($root, $private) : km_portal_fix_rollback($root, $private);
    }
    $rows = km_portal_fix_plan($root);
} catch (Throwable $exception) { $error = $exception->getMessage(); }
finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
if ($cli) {
    echo $message."\n";
    foreach ($rows as $relative => $row) echo ($row['changed'] ? 'DA AGGIORNARE ' : 'GIÀ PRESENTE ').$relative."\n";
    if ($error) fwrite(STDERR, $error."\n");
    exit($error ? 1 : 0);
}
if ($error) http_response_code(409);
echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Aggiornamento portale KMoney</title><style>body{font:16px/1.5 system-ui;max-width:850px;margin:40px auto;padding:0 20px;color:#182b46;background:#f4f6fa}section{background:white;border:1px solid #d5deeb;border-radius:12px;padding:24px}button,input{font:inherit;padding:10px;max-width:100%;margin:5px 0}button{cursor:pointer}label{display:block}input[name=root]{width:100%}td{padding:10px;border-bottom:1px solid #d5deeb;overflow-wrap:anywhere}table{width:100%;table-layout:fixed}p{overflow-wrap:anywhere}.error{color:#a12727}.ok{color:#17643c}</style><section><h1>Correzioni portale</h1><p>Corregge il totale KYCard nella dashboard, gli avvisi saldo per privati e delegati e il profilo nella pagina Sicurezza. Quattro file applicativi, nessuna migration e nessuna modifica ai saldi.</p>';
if ($message) echo '<p class="ok">'.km_portal_fix_h($message).'</p>';
if ($error) echo '<p class="error">'.km_portal_fix_h($error).'</p>';
echo '<form method="post"><input type="hidden" name="token" value="'.km_portal_fix_h($token).'"><input type="hidden" name="csrf" value="'.km_portal_fix_h(hash_hmac('sha256', $root, $token)).'"><label>Cartella Laravel <input name="root" value="'.km_portal_fix_h($root ?: $rootInput).'" required></label><button name="action" value="check">Ricontrolla</button>';
if ($rows) {
    echo '<table><tr><th>File</th><th>Stato</th></tr>';
    foreach ($rows as $relative => $row) echo '<tr><td>'.km_portal_fix_h($relative).'</td><td>'.($row['changed'] ? 'Da aggiornare' : 'Già presente').'</td></tr>';
    echo '</table>';
    if (!$error && array_filter($rows, fn ($row) => $row['changed'])) echo '<button name="action" value="apply">Applica aggiornamento con backup</button>';
}
if ($private && is_file($private.'/latest')) echo '<button name="action" value="rollback">Ripristina versione precedente</button>';
if ($root) echo '<button name="action" value="delete">Elimina questo script</button>';
echo '</form><p>Dopo l’aggiornamento: apri il portale, ricarica con Ctrl+F5 e verifica la navigazione. Poi elimina lo script con il pulsante qui sopra.</p></section></html>';
